<?php

declare(strict_types=1);

namespace App\Service\Billing;

/**
 * Émission refusée : il manque des mentions obligatoires sur le client.
 * Une facture émise est figée, elle ne doit donc pas partir incomplète.
 */
final class InvoiceBuyerIncompleteException extends \DomainException
{
    /**
     * @param list<string> $missingFields libellés lisibles (« adresse », « SIRET »…)
     */
    public function __construct(
        public readonly array $missingFields,
    ) {
        parent::__construct(sprintf(
            'Facture non envoyée : coordonnées du client incomplètes (%s). Le manager doit compléter son profil.',
            implode(', ', $missingFields),
        ));
    }
}
