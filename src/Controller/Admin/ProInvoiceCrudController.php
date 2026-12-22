<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Invoice;
use App\Entity\Order;
use App\Repository\InvoiceRepository;
use App\Service\Billing\Document\InvoiceDocument;
use App\Service\Billing\Document\InvoicePdfRenderer;
use App\Service\Billing\Document\OrderInvoiceDocumentFactory;
use App\Service\Billing\OrderFacturXGenerator;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Factures Pro (abonnement payé en ligne), côté admin : consultation seule.
 *
 * Pendant de InvoiceCrudController (factures Team), centré sur la Facture et
 * non sur la Commande (OrderCrudController). Une facture Pro est créée, figée,
 * numérotée et payée en une fois au paiement (PaymentController) : pas de
 * brouillon, pas d'envoi, pas de « marquer payée ». Rien ne se modifie ni ne se
 * supprime ici : c'est un document légal.
 *
 * Les montants sont portés par la commande (Order), pas par la facture.
 *
 * @extends AbstractCrudController<Invoice>
 */
#[IsGranted('ROLE_ADMIN')]
final class ProInvoiceCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly OrderInvoiceDocumentFactory $documentFactory,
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
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.type = :orderType')
            ->setParameter('orderType', Invoice::TYPE_ORDER);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Facture Pro')
            ->setEntityLabelInPlural('Factures Pro')
            ->setPageTitle(Crud::PAGE_INDEX, 'Factures Pro')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Invoice $invoice): string => 'Facture #'.($invoice->getNum() ?? $invoice->getId()))
            ->setDefaultSort(['num' => 'DESC'])
            ->setSearchFields([
                'num',
                'order.billingName',
                'order.user.email',
                'order.user.firstName',
                'order.user.lastName',
            ])
            ->showEntityActionsInlined();
    }

    public function configureActions(Actions $actions): Actions
    {
        $download = Action::new('downloadFacturX', 'Télécharger', 'fa-solid fa-file-arrow-down')
            ->linkToCrudAction('downloadFacturX')
            ->displayIf(static fn (Invoice $invoice): bool => $invoice->getOrder() !== null && $invoice->getNum() !== null);

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $download)
            ->add(Crud::PAGE_DETAIL, $download)
            // Document légal émis au paiement : jamais créé, modifié ni supprimé à la main.
            // disable() interdit aussi l'accès direct par URL.
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('order', 'Commande'))
            ->add(DateTimeFilter::new('issuedAt', 'Date de facture'))
            ->add(DateTimeFilter::new('paidAt', 'Payée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        if ($pageName === Crud::PAGE_INDEX) {
            yield IntegerField::new('num', 'N° facture')
                ->formatValue(static fn ($value): string => $value !== null ? (string) $value : '-');

            yield DateField::new('issuedAt', 'Date de facture')
                ->setFormat('dd/MM/yyyy')
                ->formatValue(static fn ($value, Invoice $invoice): string => $invoice->getIssuedAt()?->format('d/m/Y') ?? '-');

            // Statut de la facture, complété d'un badge si la commande a été remboursée
            yield TextField::new('statusLabel', 'Statut')
                ->formatValue(static function ($value, Invoice $invoice): string {
                    $html = sprintf('<span class="badge %s">%s</span>', $invoice->getStatusBadgeClass(), $invoice->getStatusLabel());

                    if ($invoice->getOrder()?->getStatus() === Order::STATUS_REFUND) {
                        $html .= ' <span class="badge bg-warning-subtle text-warning-emphasis">Remboursée</span>';
                    }

                    return $html;
                })
                ->renderAsHtml();

            // Champs explicites sur des propriétés imbriquées : un Field générique sur
            // l'association serait remplacé par EasyAdmin en perdant formatValue().
            yield TextField::new('order.user.lastName', 'Abonné')
                ->setSortable(false)
                ->formatValue(static function ($value, Invoice $invoice): string {
                    $user = $invoice->getOrder()?->getUser();

                    if ($user === null) {
                        return '-';
                    }

                    $name = trim(($user->getFirstName() ?? '').' '.($user->getLastName() ?? ''));

                    return $name !== '' ? $name : (string) $user->getEmail();
                });

            // Nom de facturation figé à l'émission, sinon celui saisi à la commande
            yield TextField::new('order.billingName', 'Facturé à')
                ->formatValue(static fn ($value, Invoice $invoice): string => trim((string) ($invoice->getBuyerSnapshot()['name'] ?? $value)) ?: '-');

            yield TextField::new('order.plan.name', 'Formule')
                ->setSortable(false)
                ->formatValue(static fn ($value): string => trim((string) $value) ?: '-');

            // billingPeriod (mois Team) vaut toujours '-' ici : sert de support à la période d'abonnement
            yield TextField::new('billingPeriod', 'Période')
                ->setSortable(false)
                ->formatValue(static fn ($value, Invoice $invoice): string => self::period($invoice->getOrder()));

            yield NumberField::new('order.totalHt', 'Total HT')
                ->formatValue(static fn ($value): string => self::money($value));

            yield NumberField::new('order.vatAmount', 'TVA')
                ->formatValue(static fn ($value): string => self::money($value));

            // totalTtc n'est pas renseigné sur une facture Pro : calculé depuis la commande
            yield NumberField::new('totalTtc', 'Total TTC')
                ->setSortable(false)
                ->formatValue(static fn ($value, Invoice $invoice): string => self::money($invoice->getOrder()?->getTotalTTC()));

            yield DateTimeField::new('paidAt', 'Payée le')
                ->setFormat('dd/MM/yyyy HH:mm');

            return;
        }

        if ($pageName === Crud::PAGE_DETAIL) {
            yield FormField::addTab('Facture')
                ->setIcon('fa-solid fa-file-invoice');

            // Même InvoiceDocument que le PDF (propriété virtuelle : voir InvoiceCrudController)
            yield Field::new('invoiceDocument', false)
                ->formatValue(fn ($value, Invoice $invoice): ?InvoiceDocument => $this->buildDocument($invoice))
                ->setTemplatePath('Admin/Invoice/detail_document.html.twig');

            yield FormField::addTab('Prévisualisation')
                ->setIcon('fa-solid fa-eye');

            yield Field::new('id', false)
                ->setTemplatePath('Admin/Invoice/team_report_invoice_preview.html.twig');
        }
    }

    /**
     * Factur-X régénéré depuis la commande (même document que la vue détail).
     */
    public function downloadFacturX(
        Request $request,
        InvoiceRepository $invoiceRepository,
        OrderFacturXGenerator $facturXGenerator,
    ): Response {
        $order = $this->getProInvoiceFromRequest($request, $invoiceRepository)->getOrder();

        try {
            $path = $facturXGenerator->generate($order);
        } catch (\LogicException $exception) {
            throw $this->createNotFoundException($exception->getMessage());
        }

        return $this->file($path, basename($path), ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    public function previewPdf(
        Request $request,
        InvoiceRepository $invoiceRepository,
        InvoicePdfRenderer $pdfRenderer,
    ): Response {
        $invoice = $this->getProInvoiceFromRequest($request, $invoiceRepository);

        try {
            $pdfContent = $pdfRenderer->render($this->documentFactory->create($invoice->getOrder()));
        } catch (\LogicException $exception) {
            throw $this->createNotFoundException($exception->getMessage());
        }

        $disposition = $request->query->getBoolean('inline', true)
            ? ResponseHeaderBag::DISPOSITION_INLINE
            : ResponseHeaderBag::DISPOSITION_ATTACHMENT;

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Cache-Control', 'max-age=0, must-revalidate, private');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $disposition,
            sprintf('Mileo_Facture_%s_preview.pdf', $invoice->getNum() ?? $invoice->getId()),
        ));

        return $response;
    }

    private function buildDocument(Invoice $invoice): ?InvoiceDocument
    {
        $order = $invoice->getOrder();

        if ($order === null) {
            return null;
        }

        try {
            return $this->documentFactory->create($order);
        } catch (\LogicException) {
            return null;
        }
    }

    /**
     * Facture Pro rattachée à une commande, sinon 404.
     */
    private function getProInvoiceFromRequest(Request $request, InvoiceRepository $invoiceRepository): Invoice
    {
        $invoiceId = $request->query->get('entityId');
        $invoice = $invoiceId !== null ? $invoiceRepository->find($invoiceId) : null;

        if (!$invoice instanceof Invoice || !$invoice->isOrderInvoice() || $invoice->getOrder() === null) {
            throw $this->createNotFoundException('Facture Pro introuvable.');
        }

        return $invoice;
    }

    private static function period(?Order $order): string
    {
        $start = $order?->getCreatedAt();
        $end = $order?->getSubscriptionEnd();

        if ($start === null || $end === null) {
            return '-';
        }

        return sprintf('%s → %s', $start->format('d/m/Y'), $end->format('d/m/Y'));
    }

    private static function money(mixed $value): string
    {
        return $value === null ? '-' : number_format((float) $value, 2, ',', ' ').' €';
    }
}
