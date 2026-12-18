<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

/**
 * Représentation normalisée d'une facture Mileo, quelle que soit son origine
 * (commande Pro, facture mensuelle Team).
 *
 * C'est l'unique entrée du rendu PDF (Twig) et du XML Factur-X : les deux
 * restent ainsi strictement cohérents. Seul le bloc spécifique au type
 * (présentation de l'offre, annexes) varie, via `template` et `extra`.
 */
final readonly class InvoiceDocument
{
    public const TYPE_PRO = 'pro';
    public const TYPE_TEAM = 'team';

    /**
     * @param list<InvoiceLine>    $lines
     * @param array<string, mixed> $extra données propres au type, passées au template
     */
    public function __construct(
        public string $type,
        public string $number,
        public \DateTimeImmutable $issueDate,
        public InvoiceParty $seller,
        public InvoiceParty $buyer,
        public array $lines,
        public float $totalHt,
        public float $vatRate,
        public float $vatAmount,
        public float $totalTtc,
        public InvoicePayment $payment,
        public string $subject,
        public string $periodLabel = '',
        public ?\DateTimeImmutable $periodStart = null,
        public ?\DateTimeImmutable $periodEnd = null,
        public array $extra = [],
    ) {
    }

    public function template(): string
    {
        return sprintf('Billing/Invoice/%s.html.twig', $this->type);
    }

    public function filename(): string
    {
        return sprintf('Mileo_Facture_%s.pdf', $this->number);
    }

    public function amountDue(): float
    {
        return $this->payment->isSettled() ? 0.0 : $this->totalTtc;
    }
}
