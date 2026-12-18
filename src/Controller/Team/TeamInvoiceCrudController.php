<?php

declare(strict_types=1);

namespace App\Controller\Team;

use App\Entity\Invoice;
use App\Entity\User;
use App\Enum\InvoiceStatus;
use App\Service\Billing\Document\InvoiceDocument;
use App\Service\Billing\Document\TeamInvoiceDocumentFactory;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Factures Team, côté manager : consultation et téléchargement uniquement.
 *
 * Le manager ne voit que SES factures émises (envoyées ou payées) : jamais un
 * brouillon, jamais la facture d'un autre client. Ce contrôle est fait sur la
 * liste (requête) ET sur le détail / le téléchargement (accès direct par id).
 * Le cycle de vie (envoi, paiement, suppression) reste dans l'admin
 * (App\Controller\Admin\InvoiceCrudController).
 *
 * @extends AbstractCrudController<Invoice>
 */
#[IsGranted('ROLE_MANAGER')]
final class TeamInvoiceCrudController extends AbstractCrudController
{
    /** Statuts visibles par le client : factures émises uniquement. */
    private const ISSUED_STATUSES = [InvoiceStatus::SENT, InvoiceStatus::PAID];

    public function __construct(
        private readonly TeamInvoiceDocumentFactory $documentFactory,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Invoice::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Facture')
            ->setEntityLabelInPlural('Factures')
            ->setPageTitle(Crud::PAGE_INDEX, 'Mes factures')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Invoice $invoice): string => 'Facture n° '.$invoice->getNum())
            ->setDefaultSort(['issuedAt' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(['num'])
            ->showEntityActionsInlined();
    }

    public function configureActions(Actions $actions): Actions
    {
        $download = Action::new('download', 'Télécharger', 'fa-solid fa-file-arrow-down')
            ->linkToCrudAction('download')
            ->displayIf(static fn (Invoice $invoice): bool => $invoice->getFacturXPath() !== null && is_file($invoice->getFacturXPath()));

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $download)
            ->add(Crud::PAGE_DETAIL, $download)
            // disable() (et non remove()) : interdit aussi l'accès direct par URL
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.type = :teamType')
            ->andWhere('entity.teamManager = :me')
            ->andWhere('entity.status IN (:issued)')
            ->setParameter('teamType', Invoice::TYPE_TEAM_REPORT)
            ->setParameter('me', $this->getUser())
            ->setParameter('issued', self::ISSUED_STATUSES);
    }

    public function configureFields(string $pageName): iterable
    {
        if ($pageName === Crud::PAGE_INDEX) {
            yield IntegerField::new('num', 'N° facture')
                ->formatValue(static fn ($value): string => (string) $value);

            yield DateField::new('issuedAt', 'Date de facture')
                ->setFormat('dd/MM/yyyy');

            yield TextField::new('billingPeriod', 'Période');

            yield IntegerField::new('billedMembersCount', 'Collaborateurs facturés');

            yield NumberField::new('totalHt', 'Total HT')
                ->formatValue(static fn ($value): string => self::money($value));

            yield NumberField::new('totalTtc', 'Total TTC')
                ->formatValue(static fn ($value): string => self::money($value));

            yield TextField::new('statusLabel', 'Statut')
                ->formatValue(static fn ($value, Invoice $invoice): string => sprintf(
                    '<span class="badge %s">%s</span>',
                    $invoice->getStatus() === InvoiceStatus::PAID ? 'badge-success' : 'badge-warning',
                    $invoice->getStatus() === InvoiceStatus::PAID ? 'Payée' : 'À régler',
                ))
                ->renderAsHtml();

            return;
        }

        if ($pageName === Crud::PAGE_DETAIL) {
            // Même InvoiceDocument que le PDF (propriété virtuelle : voir InvoiceCrudController)
            yield Field::new('invoiceDocument', false)
                ->formatValue(fn ($value, Invoice $invoice): ?InvoiceDocument => $this->buildDocument($invoice))
                ->setCustomOption('audience', 'customer')
                ->setTemplatePath('Admin/Invoice/detail_document.html.twig');
        }
    }

    /**
     * @param AdminContext<Invoice> $context
     */
    public function detail(AdminContext $context)
    {
        $this->denyUnlessOwnIssuedInvoice($context->getEntity()->getInstance());

        return parent::detail($context);
    }

    /**
     * Fichier Factur-X tel qu'émis (document légal), jamais régénéré ici.
     *
     * @param AdminContext<Invoice> $context
     */
    #[AdminRoute(path: '/{entityId}/download', name: 'download', options: ['methods' => ['GET']])]
    public function download(AdminContext $context): Response
    {
        $invoice = $context->getEntity()->getInstance();
        $this->denyUnlessOwnIssuedInvoice($invoice);

        $path = $invoice->getFacturXPath();

        if ($path === null || !is_file($path)) {
            throw $this->createNotFoundException('Le fichier de cette facture est introuvable.');
        }

        return $this->file($path, sprintf('Mileo_Facture_%s.pdf', $invoice->getNum()), ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    private function denyUnlessOwnIssuedInvoice(mixed $invoice): void
    {
        /** @var User $me */
        $me = $this->getUser();

        if (
            !$invoice instanceof Invoice
            || !$invoice->isTeamReportInvoice()
            || $invoice->getTeamManager()?->getId() !== $me->getId()
            || !in_array($invoice->getStatus(), self::ISSUED_STATUSES, true)
        ) {
            // 404 plutôt que 403 : ne pas révéler l'existence d'une facture qui n'est pas la sienne
            throw $this->createNotFoundException('Facture introuvable.');
        }
    }

    private function buildDocument(Invoice $invoice): ?InvoiceDocument
    {
        try {
            return $this->documentFactory->create($invoice);
        } catch (\LogicException) {
            return null;
        }
    }

    private static function money(mixed $value): string
    {
        return $value === null ? '-' : number_format((float) $value, 2, ',', ' ').' €';
    }
}
