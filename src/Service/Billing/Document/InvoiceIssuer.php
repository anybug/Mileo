<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Identité de l'émetteur (Anybug / Mileo) et conditions de règlement communes.
 *
 * Source unique : variables d'environnement BILLING_*, avec valeurs par
 * défaut déclarées dans config/services.yaml.
 */
final class InvoiceIssuer
{
    public function __construct(
        #[Autowire(env: 'BILLING_COMPANY_NAME')] private readonly string $name,
        #[Autowire(env: 'BILLING_COMPANY_ADDRESS')] private readonly string $address,
        #[Autowire(env: 'BILLING_COMPANY_POSTAL_CODE')] private readonly string $postalCode,
        #[Autowire(env: 'BILLING_COMPANY_CITY')] private readonly string $city,
        #[Autowire(env: 'BILLING_COMPANY_PHONE')] private readonly string $phone,
        #[Autowire(env: 'BILLING_COMPANY_SIREN')] private readonly string $siren,
        #[Autowire(env: 'BILLING_COMPANY_VAT_NUMBER')] private readonly string $vatNumber,
        #[Autowire(env: 'CONTACT_EMAIL')] private readonly string $email,
        #[Autowire(env: 'BILLING_BANK_ACCOUNT_HOLDER')] private readonly string $accountHolder,
        #[Autowire(env: 'BILLING_IBAN')] private readonly string $iban,
        #[Autowire(env: 'BILLING_BIC')] private readonly string $bic,
        #[Autowire(env: 'BILLING_LATE_PAYMENT_RATE')] private readonly string $latePaymentRate,
        #[Autowire(env: 'int:BILLING_PAYMENT_TERM_DAYS')] private readonly int $paymentTermDays,
    ) {
    }

    public function party(): InvoiceParty
    {
        return new InvoiceParty(
            name: trim($this->name),
            address: trim($this->address),
            postalCode: trim($this->postalCode),
            city: trim($this->city),
            countryCode: 'FR',
            email: trim($this->email),
            phone: trim($this->phone),
            siren: trim($this->siren),
            vatNumber: trim($this->vatNumber),
        );
    }

    /**
     * Modalités d'une facture à régler par virement.
     */
    public function transferPayment(\DateTimeImmutable $issueDate, string $reference): InvoicePayment
    {
        return new InvoicePayment(
            dueDate: $issueDate->modify(sprintf('+%d days', $this->paymentTermDays)),
            termDays: $this->paymentTermDays,
            reference: $reference,
            accountHolder: trim($this->accountHolder),
            iban: trim($this->iban),
            bic: trim($this->bic),
            latePaymentRate: trim($this->latePaymentRate),
        );
    }

    /**
     * Modalités d'une facture déjà acquittée (paiement en ligne).
     */
    public function settledPayment(\DateTimeImmutable $settledAt, string $method, string $reference): InvoicePayment
    {
        return new InvoicePayment(
            settledAt: $settledAt,
            settledMethod: $method,
            reference: $reference,
            latePaymentRate: trim($this->latePaymentRate),
        );
    }
}
