<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\User;

/**
 * Source unique des coordonnées client d'une facture (Pro et Team).
 *
 * Les coordonnées sont figées sur la facture (Invoice::buyerSnapshot) au moment
 * de son émission : paiement pour une commande Pro, envoi pour une facture Team.
 * Une facture figée ne change plus, même si le profil ou la commande évoluent.
 *
 * Tant qu'une facture n'est pas figée (brouillon Team, ancienne facture),
 * buyerFor*() fournit les coordonnées en direct.
 */
final class InvoiceBuyerFreezer
{
    /**
     * Coordonnées issues de la commande Pro : adresse saisie au passage de
     * commande, e-mail et SIRET du compte.
     */
    public function buyerForOrder(Order $order): InvoiceParty
    {
        $user = $order->getUser();

        $address = trim((string) $order->getBillingAddress());
        $postalCode = trim((string) $order->getBillingPostcode());
        $city = trim((string) $order->getBillingCity());

        // Commande sans adresse de facturation (anciennes commandes) :
        // on reprend l'adresse du profil, en bloc pour rester cohérent.
        if ($address === '' && $postalCode === '' && $city === '' && $user !== null) {
            $address = trim((string) $user->getAddress());
            $postalCode = trim((string) $user->getPostCode());
            $city = trim((string) $user->getCity());
        }

        return new InvoiceParty(
            name: trim((string) $order->getBillingName()) ?: 'Client Mileo',
            address: $address,
            postalCode: $postalCode,
            city: $city,
            email: trim((string) $user?->getEmail()),
            siret: trim((string) $user?->getSiret()),
        );
    }

    /**
     * Coordonnées issues du profil du manager Team.
     */
    public function buyerForTeamManager(User $manager): InvoiceParty
    {
        $fullName = trim(sprintf('%s %s', $manager->getFirstName() ?? '', $manager->getLastName() ?? ''));
        $company = trim((string) $manager->getCompany());
        $name = $company !== '' ? $company : ($fullName !== '' ? $fullName : 'Client Mileo');

        return new InvoiceParty(
            name: $name,
            address: trim((string) $manager->getAddress()),
            postalCode: trim((string) $manager->getPostCode()),
            city: trim((string) $manager->getCity()),
            email: trim((string) $manager->getEmail()),
            siret: trim((string) $manager->getSiret()),
            attention: $fullName !== $name ? $fullName : '',
        );
    }

    /**
     * Mentions obligatoires du client absentes, en libellés lisibles.
     * Règle unique, utilisée pour bloquer l'émission et pour avertir dans l'admin.
     *
     * @return list<string>
     */
    public function missingMandatoryFields(InvoiceParty $buyer): array
    {
        $missing = [];

        if ($buyer->address === '') {
            $missing[] = 'adresse';
        }
        if ($buyer->postalCode === '') {
            $missing[] = 'code postal';
        }
        if ($buyer->city === '') {
            $missing[] = 'ville';
        }
        if ($buyer->legalId() === '') {
            $missing[] = 'SIRET';
        }

        return $missing;
    }

    /**
     * Coordonnées à imprimer : figées si la facture l'est, sinon fournies
     * par $live (lecture en direct).
     *
     * @param callable(): InvoiceParty $live
     */
    public function resolve(?Invoice $invoice, callable $live): InvoiceParty
    {
        if ($invoice !== null && $invoice->hasFrozenBuyer()) {
            return InvoiceParty::fromArray($invoice->getBuyerSnapshot() ?? []);
        }

        return $live();
    }

    /**
     * Fige les coordonnées d'une facture Pro. Idempotent. Ne flushe pas.
     */
    public function freezeForOrder(Invoice $invoice, Order $order): void
    {
        if ($invoice->hasFrozenBuyer()) {
            return;
        }

        $invoice->setBuyerSnapshot($this->buyerForOrder($order)->toArray());
    }

    /**
     * Fige les coordonnées d'une facture Team. Idempotent. Ne flushe pas.
     */
    public function freezeForTeam(Invoice $invoice): void
    {
        if ($invoice->hasFrozenBuyer()) {
            return;
        }

        $manager = $invoice->getTeamManager();

        if ($manager === null) {
            return;
        }

        $invoice->setBuyerSnapshot($this->buyerForTeamManager($manager)->toArray());
    }
}
