<?php

declare(strict_types=1);

namespace App\Service\Billing\Document;

/**
 * Une partie de la facture (émetteur ou client), indépendante de l'entité source.
 *
 * Même structure pour Pro et Team : le PDF et le XML Factur-X lisent
 * exactement les mêmes champs.
 */
final readonly class InvoiceParty
{
    public function __construct(
        public string $name,
        public string $address = '',
        public string $postalCode = '',
        public string $city = '',
        public string $countryCode = 'FR',
        public string $email = '',
        public string $phone = '',
        public string $siren = '',
        public string $siret = '',
        public string $vatNumber = '',
        /** Contact « à l'attention de », s'il diffère du nom. */
        public string $attention = '',
    ) {
    }

    /**
     * Forme sérialisable (JSON) pour figer la partie sur une facture émise.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $known = array_keys(get_class_vars(self::class));
        $values = array_map(
            static fn (mixed $value): string => (string) $value,
            array_intersect_key($data, array_flip($known)),
        );

        return new self(...$values + ['name' => '']);
    }

    public function postalCodeAndCity(): string
    {
        return trim($this->postalCode.' '.$this->city);
    }

    /**
     * Identifiant légal de l'entreprise : SIREN, ou à défaut les 9 premiers
     * chiffres du SIRET.
     */
    public function legalId(): string
    {
        $siren = preg_replace('/\D/', '', $this->siren) ?? '';

        if ($siren !== '') {
            return $siren;
        }

        $siret = preg_replace('/\D/', '', $this->siret) ?? '';

        return strlen($siret) >= 9 ? substr($siret, 0, 9) : '';
    }
}
