<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\Billing\TeamReportInvoiceBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class TeamReportInvoiceController extends AbstractController
{
    #[Route(
        path: '/admin/team/{manager}/reports-invoice/{year}/{month}/draft',
        name: 'admin_team_report_invoice_draft',
        methods: ['POST'],
    )]
    public function draft(
        User $manager,
        int $year,
        int $month,
        Request $request,
        TeamReportInvoiceBuilder $invoiceBuilder,
        AdminUrlGenerator $adminUrlGenerator,
    ): Response {
        $tokenId = $this->getTokenId('Draft', $manager, $year, $month);

        if (!$this->isCsrfTokenValid($tokenId, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $invoice = $invoiceBuilder->createOrUpdateDraft($manager, $year, $month);

        $this->addFlash(
            'success',
            sprintf('Le brouillon de facture %s a été créé. Vérifiez-le avant de l’envoyer : il sera numéroté à l’émission.', $invoice->getBillingPeriod()),
        );

        // Créer → vérifier → envoyer : le cycle de vie se pilote depuis la facture
        return $this->redirect(
            $adminUrlGenerator
                ->unsetAll()
                ->setDashboard(DashboardController::class)
                ->setController(InvoiceCrudController::class)
                ->setAction(Action::DETAIL)
                ->setEntityId($invoice->getId())
                ->generateUrl()
        );
    }

    private function getTokenId(string $action, User $manager, int $year, int $month): string
    {
        return sprintf(
            'team_report_invoice_%s_%d_%04d_%02d',
            $action,
            $manager->getId(),
            $year,
            $month,
        );
    }
}