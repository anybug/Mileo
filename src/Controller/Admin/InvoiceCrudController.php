<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use App\Repository\InvoiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use App\Service\Billing\BillableMembersResolver;
use App\Service\Billing\InvoiceBuyerIncompleteException;
use App\Service\Billing\TeamReportInvoiceStatusWorkflow;
use App\Service\Billing\Document\InvoiceDocument;
use App\Service\Billing\Document\InvoicePdfRenderer;
use App\Service\Billing\Document\OrderInvoiceDocumentFactory;
use App\Service\Billing\Document\TeamInvoiceDocumentFactory;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Invoice>
 */
#[IsGranted('ROLE_ADMIN')]
final class InvoiceCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly InvoiceRepository $invoiceRepository,
        private readonly BillableMembersResolver $billableMembersResolver,
        private readonly TeamInvoiceDocumentFactory $teamDocumentFactory,
        private readonly OrderInvoiceDocumentFactory $orderDocumentFactory,
        private readonly TeamReportInvoiceStatusWorkflow $invoiceWorkflow,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Invoice::class;
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        $queryBuilder = parent::createIndexQueryBuilder(
            $searchDto,
            $entityDto,
            $fields,
            $filters,
        );

        $queryBuilder
            ->andWhere('entity.type = :teamReportType')
            ->setParameter('teamReportType', Invoice::TYPE_TEAM_REPORT);

        return $queryBuilder;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Facture Team')
            ->setEntityLabelInPlural('Factures Team')
            ->setPageTitle(Crud::PAGE_INDEX, 'Factures Team')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Invoice $invoice): string => $invoice->getNum() !== null
                ? 'Facture #'.$invoice->getNum()
                : 'Brouillon de facture – '.$invoice->getBillingPeriod())
            ->setDefaultSort([
                'num' => 'DESC',
            ])
            ->setSearchFields([
                'num',
                'type',
                'status',
                'teamManager.email',
                'teamManager.company',
                'teamManager.firstName',
                'teamManager.lastName',
            ]);
    }

    /**
     * Tout le cycle de vie d'une facture se pilote ici (et non depuis le
     * récapitulatif Team, qui ne fait que créer le brouillon d'un mois).
     */
    public function configureActions(Actions $actions): Actions
    {
        $downloadFacturX = Action::new('downloadFacturX', 'Télécharger', 'fa-solid fa-file-invoice')
            ->linkToCrudAction('downloadFacturX')
            ->displayIf(static fn (Invoice $invoice): bool => $invoice->getFacturXPath() !== null && is_file($invoice->getFacturXPath()));

        // Envoi : POST + jeton CSRF, après confirmation (action irréversible)
        $send = Action::new('sendInvoice', 'Envoyer', 'fa-solid fa-paper-plane')
            ->linkToUrl(fn (Invoice $invoice): string => $this->transitionUrl('sendInvoice', $invoice))
            ->renderAsForm()
            ->asSuccessAction()
            ->askConfirmation(
                'La facture va être figée (effectif, coordonnées du client, date), générée puis envoyée par e-mail au manager. Elle ne pourra plus être modifiée ni supprimée. Confirmer l’envoi ?',
                'Envoyer',
            )
            ->displayIf(fn (Invoice $invoice): bool => $this->invoiceWorkflow->canMarkAsSent($invoice));

        $markPaid = Action::new('markPaid', 'Marquer payée', 'fa-solid fa-check')
            ->linkToUrl(fn (Invoice $invoice): string => $this->transitionUrl('markPaid', $invoice))
            ->renderAsForm()
            ->asSuccessAction()
            ->askConfirmation('Cette facture sera marquée comme payée. Confirmer le paiement ?', 'Confirmer le paiement')
            ->displayIf(fn (Invoice $invoice): bool => $this->invoiceWorkflow->canMarkAsPaid($invoice));

        $markPaidBatch = Action::new('markPaidBatch', 'Marquer payées', 'fa-solid fa-check')
            ->linkToCrudAction('markPaidBatch')
            ->createAsBatchAction();

        // Seule une facture non émise (brouillon) peut être supprimée
        $isDraft = static fn (Invoice $invoice): bool => $invoice->getStatus() === InvoiceStatus::DRAFT;

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $send)
            ->add(Crud::PAGE_INDEX, $markPaid)
            ->add(Crud::PAGE_INDEX, $downloadFacturX)
            ->addBatchAction($markPaidBatch)
            ->add(Crud::PAGE_DETAIL, $send)
            ->add(Crud::PAGE_DETAIL, $markPaid)
            ->add(Crud::PAGE_DETAIL, $downloadFacturX)

            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf($isDraft))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->displayIf($isDraft))

            // Factures créées par le workflow uniquement, jamais modifiées à la main :
            // disable() interdit aussi l'accès direct par URL
            ->disable(Action::NEW, Action::EDIT, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices([
                'Brouillon' => InvoiceStatus::DRAFT,
                'Envoyée' => InvoiceStatus::SENT,
                'Payée' => InvoiceStatus::PAID,
            ]))
            ->add(NumericFilter::new('billingYear', 'Année de facturation'))
            ->add(NumericFilter::new('billingMonth', 'Mois de facturation'))
            ->add(DateTimeFilter::new('issuedAt', 'Date de facture'))
            ->add(DateTimeFilter::new('sentAt', 'Envoyée le'))
            ->add(DateTimeFilter::new('paidAt', 'Payée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        if ($pageName === Crud::PAGE_INDEX) {

            // Numéro attribué à l'émission : un brouillon n'en a pas encore
            yield IntegerField::new('num', 'N° facture')
                ->formatValue(static fn ($value): string => $value !== null ? (string) $value : 'Brouillon');

            // Date de facture (émission) ; un brouillon n'est pas encore émis
            yield DateField::new('issuedAt', 'Date de facture')
                ->setFormat('dd/MM/yyyy')
                ->formatValue(static fn ($value, Invoice $invoice): string => $invoice->getIssuedAt()?->format('d/m/Y') ?? '-');

            yield TextField::new('statusLabel', 'Statut')
                ->formatValue(static function ($value, Invoice $invoice): string {
                    return sprintf(
                        '<span class="badge %s">%s</span>',
                        $invoice->getStatusBadgeClass(),
                        $invoice->getStatusLabel(),
                    );
                })
                ->renderAsHtml();

            // Champs explicites sur des propriétés imbriquées : un Field générique sur
            // l'association serait remplacé par EasyAdmin en perdant formatValue().
            yield TextField::new('teamManager.lastName', 'Abonné')
                ->formatValue(static function ($value, Invoice $invoice): string {
                    $manager = $invoice->getTeamManager();

                    if ($manager === null) {
                        return '-';
                    }

                    $name = trim(($manager->getFirstName() ?? '').' '.($manager->getLastName() ?? ''));

                    return $name !== '' ? $name : (string) $manager->getEmail();
                });

            yield TextField::new('teamManager.company', 'Raison sociale')
                ->formatValue(static fn ($value): string => trim((string) $value) ?: '-');

            yield TextField::new('billingPeriod', 'Période');

            // IntegerField explicite : TextField refuse l'entier figé, et un Field générique
            // sur une propriété mappée est remplacé par EasyAdmin… en perdant formatValue().
            // Une chaîne renvoyée par formatValue() est rendue en HTML.
            yield IntegerField::new('billedMembersCount', 'Collaborateurs facturés')
                ->formatValue(fn ($value, Invoice $invoice): string => $this->formatBilledMembersCount($invoice))
            ;

            yield NumberField::new('totalHt', 'Total HT')
                ->formatValue(static fn ($value): string => $value === null ? '-' : number_format((float) $value, 2, ',', ' ').' €');

            yield NumberField::new('vatAmount', 'TVA')
                ->formatValue(static fn ($value): string => $value === null ? '-' : number_format((float) $value, 2, ',', ' ').' €');

            yield NumberField::new('totalTtc', 'Total TTC')
                ->formatValue(static fn ($value): string => $value === null ? '-' : number_format((float) $value, 2, ',', ' ').' €');

            yield DateTimeField::new('sentAt', 'Envoyée le')
                ->setFormat('dd/MM/yyyy HH:mm');

            yield DateTimeField::new('paidAt', 'Payée le')
                ->setFormat('dd/MM/yyyy HH:mm');

            return;
        }

        if ($pageName === Crud::PAGE_DETAIL) {

            yield FormField::addTab('Facture')
                ->setIcon('fa-solid fa-file-invoice');

            // Même InvoiceDocument que le PDF : la vue reprend la disposition de la facture.
            // Propriété virtuelle volontaire : sur une propriété mappée (ex. « id »), EasyAdmin
            // remplacerait ce Field par un champ spécialisé en perdant formatValue().
            yield Field::new('invoiceDocument', false)
                ->formatValue(fn ($value, Invoice $invoice): ?InvoiceDocument => $this->buildDocument($invoice))
                ->setTemplatePath('Admin/Invoice/detail_document.html.twig');

            yield FormField::addTab('Prévisualisation')
                ->setIcon('fa-solid fa-eye');

            yield Field::new('id', false)
                ->setTemplatePath('Admin/Invoice/team_report_invoice_preview.html.twig');

            return;
        }

    }

    /**
     * Document de facture (identique au PDF), ou null s'il ne peut pas être construit
     * (facture incomplète) : la vue affiche alors un avertissement.
     */
    private function buildDocument(Invoice $invoice): ?InvoiceDocument
    {
        try {
            if ($invoice->isTeamReportInvoice()) {
                return $this->teamDocumentFactory->create($invoice);
            }

            $order = $invoice->getOrder();

            return $order !== null ? $this->orderDocumentFactory->create($order) : null;
        } catch (\LogicException) {
            return null;
        }
    }

    /**
     * Décompte figé si la facture est émise ; pour un brouillon, décompte
     * calculé en direct depuis l'effectif (il peut encore évoluer).
     */
    private function formatBilledMembersCount(Invoice $invoice): string
    {
        if ($invoice->hasFrozenBilledMembers()) {
            return (string) $invoice->getBilledMembersCount();
        }

        $manager = $invoice->getTeamManager();
        $year = $invoice->getBillingYear();
        $month = $invoice->getBillingMonth();

        if ($invoice->getStatus() !== InvoiceStatus::DRAFT || $manager === null || $year === null || $month === null) {
            return '-';
        }

        return sprintf(
            '%d <small class="text-muted" title="Brouillon : décompte recalculé depuis l\'effectif jusqu\'à l\'émission">(provisoire)</small>',
            $this->billableMembersResolver->count($manager, $year, $month),
        );
    }

    /**
     * Garde-fou serveur : une facture émise est un document légal, jamais supprimé.
     */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance->getStatus() !== InvoiceStatus::DRAFT) {
            throw $this->createAccessDeniedException('Seule une facture en brouillon (non envoyée) peut être supprimée.');
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    /**
     * @param AdminContext<Invoice> $context
     */
    #[AdminRoute(path: '/{entityId}/send', name: 'send', options: ['methods' => ['POST']])]
    public function sendInvoice(AdminContext $context, Request $request): Response
    {
        $invoice = $this->invoiceForTransition($context, $request, 'sendInvoice');

        try {
            $this->invoiceWorkflow->sent($invoice);
            $this->addFlash('success', sprintf('La facture #%s a été envoyée au manager.', $invoice->getNum()));
        } catch (InvoiceBuyerIncompleteException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirect($this->detailUrl($invoice));
    }

    /**
     * @param AdminContext<Invoice> $context
     */
    #[AdminRoute(path: '/{entityId}/mark-paid', name: 'mark_paid', options: ['methods' => ['POST']])]
    public function markPaid(AdminContext $context, Request $request): Response
    {
        $invoice = $this->invoiceForTransition($context, $request, 'markPaid');

        try {
            $this->invoiceWorkflow->paid($invoice);
            $this->addFlash('success', sprintf('La facture #%s a été marquée comme payée.', $invoice->getNum()));
        } catch (\LogicException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirect($this->detailUrl($invoice));
    }

    /**
     * @param BatchActionDto<Invoice> $batchActionDto
     */
    #[AdminRoute(path: '/batch-mark-paid', name: 'batch_mark_paid', options: ['methods' => ['POST']])]
    public function markPaidBatch(BatchActionDto $batchActionDto): Response
    {
        if (!$this->isCsrfTokenValid('ea-batch-action-markPaidBatch-'.$batchActionDto->getEntityFqcn(), $batchActionDto->getCsrfToken())) {
            throw $this->createAccessDeniedException();
        }

        $paid = [];
        $skipped = [];

        foreach ($batchActionDto->getEntityIds() as $id) {
            $invoice = $this->invoiceRepository->find($id);

            if (!$invoice instanceof Invoice) {
                continue;
            }

            if ($this->invoiceWorkflow->canMarkAsPaid($invoice)) {
                $this->invoiceWorkflow->paid($invoice);
                $paid[] = '#'.$invoice->getNum();
            } else {
                $skipped[] = '#'.$invoice->getNum();
            }
        }

        if ($paid !== []) {
            $this->addFlash('success', sprintf('Marquée(s) comme payée(s) : %s.', implode(', ', $paid)));
        }

        if ($skipped !== []) {
            $this->addFlash('warning', sprintf('Ignorée(s), car non envoyée(s) ou déjà payée(s) : %s.', implode(', ', $skipped)));
        }

        return $this->redirect($batchActionDto->getReferrerUrl());
    }

    /**
     * URL POST d'une transition, porteuse d'un jeton CSRF propre à la facture.
     */
    private function transitionUrl(string $action, Invoice $invoice): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction($action)
            ->setEntityId($invoice->getId())
            ->set('_token', $this->csrfTokenManager->getToken($this->transitionTokenId($action, $invoice))->getValue())
            ->generateUrl();
    }

    private function transitionTokenId(string $action, Invoice $invoice): string
    {
        return sprintf('invoice_%s_%d', $action, $invoice->getId());
    }

    /**
     * @param AdminContext<Invoice> $context
     */
    private function invoiceForTransition(AdminContext $context, Request $request, string $action): Invoice
    {
        $invoice = $context->getEntity()->getInstance();

        if (!$invoice instanceof Invoice || !$invoice->isTeamReportInvoice()) {
            throw $this->createNotFoundException('Facture Team introuvable.');
        }

        if (!$request->isMethod('POST')
            || !$this->isCsrfTokenValid($this->transitionTokenId($action, $invoice), $request->query->get('_token'))
        ) {
            throw $this->createAccessDeniedException();
        }

        return $invoice;
    }

    private function detailUrl(Invoice $invoice): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($invoice->getId())
            ->generateUrl();
    }

    public function downloadFacturX(
        Request $request,
        InvoiceRepository $invoiceRepository,
    ): Response {
        $invoice = $this->getInvoiceFromRequest($request, $invoiceRepository);
        $path = $invoice->getFacturXPath();

        if ($path === null || !is_file($path)) {
            throw $this->createNotFoundException('Le fichier Facture est introuvable.');
        }

        return $this->file(
            $path,
            basename($path),
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
        );
    }
    private function getInvoiceFromRequest(
        Request $request,
        InvoiceRepository $invoiceRepository,
    ): Invoice {
        $invoiceId = $request->query->get('entityId');

        if ($invoiceId === null) {
            throw $this->createNotFoundException('Identifiant de facture manquant.');
        }

        $invoice = $invoiceRepository->find($invoiceId);

        if (!$invoice instanceof Invoice) {
            throw $this->createNotFoundException('Facture introuvable.');
        }

        return $invoice;
    }

    public function previewPdf(
        Request $request,
        InvoiceRepository $invoiceRepository,
        TeamInvoiceDocumentFactory $documentFactory,
        InvoicePdfRenderer $pdfRenderer,
    ): Response {
        $invoice = $this->getInvoiceFromRequest($request, $invoiceRepository);

        if (!$invoice->isTeamReportInvoice()) {
            throw $this->createNotFoundException('Cette facture n’est pas une facture Team.');
        }

        $pdfContent = $pdfRenderer->render($documentFactory->create($invoice));

        $filename = sprintf(
            'Mileo_Facture_%s_preview.pdf',
            $invoice->getNum() ?? $invoice->getId(),
        );

        $isInline = $request->query->getBoolean('inline', true);

        $disposition = $isInline
            ? ResponseHeaderBag::DISPOSITION_INLINE
            : ResponseHeaderBag::DISPOSITION_ATTACHMENT;

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Cache-Control', 'max-age=0, must-revalidate, private');
        $response->headers->set('Pragma', 'public');
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                $disposition,
                $filename,
            ),
        );

        return $response;
    }
}