<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use App\Entity\Order;

/**
 * Commande Pro (abonnement payé en ligne) → InvoiceDocument.
 */
final class OrderInvoiceDocumentFactory
{
    public function __construct(
        private readonly InvoiceIssuer $issuer,
        private readonly InvoiceBuyerFreezer $buyerFreezer,
    ) {
    }

    public function create(Order $order): InvoiceDocument
    {
        $invoice = $order->getInvoice();

        if ($invoice === null || $invoice->getNum() === null) {
            throw new \LogicException('Impossible de générer la facture : facture ou numéro manquant.');
        }

        $this->assertConsistentTotals($order);

        $number = (string) $invoice->getNum();
        $orderDate = $this->toImmutable($order->getCreatedAt()) ?? new \DateTimeImmutable('today');
        // Date de facture figée au paiement ; à défaut (ancienne facture), date de commande.
        $issueDate = $invoice->getIssuedAt() ?? $orderDate;
        $subscriptionEnd = $this->toImmutable($order->getSubscriptionEnd());

        $totalHt = round((float) $order->getTotalHt(), 2);
        $vatAmount = round((float) $order->getVatAmount(), 2);
        $totalTtc = round((float) $order->getTotalTTC(), 2);
        $vatRate = $totalHt > 0.0 ? round($vatAmount / $totalHt * 100, 2) : 20.0;

        $planName = trim((string) $order->getPlan()) ?: 'Abonnement Mileo';
        $periodLabel = $subscriptionEnd !== null
            ? sprintf('Du %s au %s', $orderDate->format('d/m/Y'), $subscriptionEnd->format('d/m/Y'))
            : '';

        // La description n'est affichée que si elle apporte une information.
        $description = trim((string) $order->getProductDescription());

        $line = new InvoiceLine(
            label: $planName,
            description: $description !== $planName ? $description : '',
            periodLabel: $periodLabel,
            quantity: 1,
            unitPriceHt: $totalHt,
            totalHt: $totalHt,
            productCode: sprintf('MILEO-SUBSCRIPTION-%s', $order->getId() ?? 'ORDER'),
        );

        $payment = $order->getStatus() === Order::STATUS_PAID
            ? $this->issuer->settledPayment($issueDate, 'Paiement en ligne par carte bancaire', $number)
            : $this->issuer->transferPayment($issueDate, $number);

        return new InvoiceDocument(
            type: InvoiceDocument::TYPE_PRO,
            number: $number,
            issueDate: $issueDate,
            seller: $this->issuer->party(),
            buyer: $this->buyerFreezer->resolve(
                $invoice,
                fn (): InvoiceParty => $this->buyerFreezer->buyerForOrder($order),
            ),
            lines: [$line],
            totalHt: $totalHt,
            vatRate: $vatRate,
            vatAmount: $vatAmount,
            totalTtc: $totalTtc,
            payment: $payment,
            subject: 'Facture abonnement Mileo',
            periodLabel: $periodLabel,
            periodStart: $subscriptionEnd !== null ? $orderDate : null,
            periodEnd: $subscriptionEnd,
        );
    }

    private function assertConsistentTotals(Order $order): void
    {
        $totalHt = (float) $order->getTotalHt();
        $vatAmount = (float) $order->getVatAmount();
        $totalTtc = (float) $order->getTotalTTC();

        if ($totalHt < 0 || $vatAmount < 0 || $totalTtc < 0) {
            throw new \LogicException('Les montants de la facture ne peuvent pas être négatifs.');
        }

        if (abs(round($totalHt + $vatAmount, 2) - round($totalTtc, 2)) > 0.01) {
            throw new \LogicException(sprintf(
                'Les totaux de la facture sont incohérents : %.2f € HT + %.2f € de TVA ≠ %.2f € TTC.',
                $totalHt,
                $vatAmount,
                $totalTtc,
            ));
        }
    }

    private function toImmutable(?\DateTimeInterface $date): ?\DateTimeImmutable
    {
        return $date !== null ? \DateTimeImmutable::createFromInterface($date) : null;
    }
}
