<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\Invoice;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Numérotation légale des factures : continue, chronologique, sans trou.
 *
 * Format : AAMM (mois de la date de facture) + séquence sur 5 chiffres,
 * ex. 261200036. La séquence est UNIQUE pour toutes les factures (Pro et
 * Team) et ne progresse qu'à l'émission : un brouillon n'a pas de numéro,
 * sa suppression ne crée donc aucun trou.
 *
 * Réservation atomique : le numéro est écrit directement en base (UPDATE
 * conditionnel), protégé par l'index unique sur invoice.num ; en cas d'accès
 * concurrent (deux paiements simultanés), on recalcule et on réessaie.
 */
final class InvoiceNumberGenerator
{
    private const SEQUENCE_DIGITS = 100000; // 5 chiffres
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Attribue un numéro à une facture émise (persistée, avec date de facture).
     * Idempotent : une facture déjà numérotée garde son numéro.
     */
    public function assign(Invoice $invoice): int
    {
        if ($invoice->getNum() !== null) {
            return $invoice->getNum();
        }

        $issuedAt = $invoice->getIssuedAt();

        if ($invoice->getId() === null || $issuedAt === null) {
            throw new \LogicException('Numérotation impossible : la facture doit être enregistrée et avoir une date de facture.');
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $number = (int) ($issuedAt->format('ym').sprintf('%05d', $this->nextSequence()));

            try {
                $updated = $this->connection->executeStatement(
                    'UPDATE invoice SET num = :num WHERE id = :id AND num IS NULL',
                    ['num' => $number, 'id' => $invoice->getId()],
                );
            } catch (UniqueConstraintViolationException) {
                continue; // numéro pris entre-temps : on recalcule
            }

            if ($updated !== 1) {
                throw new \LogicException(sprintf('La facture #%d a déjà été numérotée par ailleurs.', $invoice->getId()));
            }

            $invoice->setNum($number);

            return $number;
        }

        throw new \RuntimeException('Impossible de réserver un numéro de facture (accès concurrents répétés).');
    }

    private function nextSequence(): int
    {
        $last = (int) $this->connection->fetchOne(
            'SELECT COALESCE(MAX(MOD(num, :digits)), 0) FROM invoice WHERE num IS NOT NULL',
            ['digits' => self::SEQUENCE_DIGITS],
        );

        if ($last + 1 >= self::SEQUENCE_DIGITS) {
            throw new \RuntimeException('Séquence de numérotation des factures épuisée (5 chiffres).');
        }

        return $last + 1;
    }
}
