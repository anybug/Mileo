<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\Order;
use App\Service\Billing\Document\FacturXInvoiceGenerator;
use App\Service\Billing\Document\OrderInvoiceDocumentFactory;

/**
 * Facture Factur-X d'une commande Pro.
 */
final class OrderFacturXGenerator
{
    public function __construct(
        private readonly OrderInvoiceDocumentFactory $documentFactory,
        private readonly FacturXInvoiceGenerator $facturXGenerator,
    ) {
    }

    /**
     * Génère la facture Factur-X et retourne son chemin absolu.
     */
    public function generate(Order $order): string
    {
        return $this->facturXGenerator->generate(
            $this->documentFactory->create($order),
            'orders',
        );
    }
}
