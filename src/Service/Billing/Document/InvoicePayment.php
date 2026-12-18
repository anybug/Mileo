<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

/**
 * Modalités de règlement.
 *
 *  - Facture acquittée (Pro, payée en ligne) : settledAt renseigné, rien à payer.
 *  - Facture à régler par virement (Team) : dueDate, délai et coordonnées bancaires.
 */
final readonly class InvoicePayment
{
    public function __construct(
        public ?\DateTimeImmutable $settledAt = null,
        public string $settledMethod = '',
        public ?\DateTimeImmutable $dueDate = null,
        public int $termDays = 0,
        public string $reference = '',
        public string $accountHolder = '',
        public string $iban = '',
        public string $bic = '',
        public string $latePaymentRate = '',
    ) {
    }

    public function isSettled(): bool
    {
        return $this->settledAt !== null;
    }

    public function hasBankDetails(): bool
    {
        return $this->iban !== '' || $this->bic !== '';
    }
}
