<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Service\Billing\Document\InvoiceBuyerFreezer;
use App\Service\Billing\Document\InvoiceParty;
use App\Service\Billing\TeamBilling\TeamBillingSummary;
use App\Service\Billing\TeamBilling\TeamBillingYearView;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Expose le récapitulatif de facturation Team au composant Twig partagé.
 *
 * Le composant est rendu comme champ EasyAdmin (pas une action de contrôleur
 * où injecter un service) : cette fonction permet d'obtenir le read model
 * directement depuis le template, pour les vues Team comme Admin.
 *
 *   {% set summary = team_billing_summary(manager, year) %}
 */
final class TeamBillingExtension extends AbstractExtension
{
    public function __construct(
        private readonly TeamBillingSummary $teamBillingSummary,
        private readonly InvoiceBuyerFreezer $buyerFreezer,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('team_billing_summary', $this->teamBillingSummary(...)),
            new TwigFunction('invoice_buyer_missing_fields', $this->invoiceBuyerMissingFields(...)),
        ];
    }

    /**
     * Mentions obligatoires manquantes pour facturer : d'un client déjà résolu
     * (InvoiceParty) ou d'un manager Team (lu en direct sur son profil).
     *
     *   {% set missing = invoice_buyer_missing_fields(manager) %}
     *
     * @return list<string>
     */
    public function invoiceBuyerMissingFields(InvoiceParty|User $buyer): array
    {
        if ($buyer instanceof User) {
            $buyer = $this->buyerFreezer->buyerForTeamManager($buyer);
        }

        return $this->buyerFreezer->missingMandatoryFields($buyer);
    }

    public function teamBillingSummary(User $manager, int $year): TeamBillingYearView
    {
        return $this->teamBillingSummary->forManager($manager, $year);
    }
}
