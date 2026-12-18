<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\User;

/**
 * Autorité unique de la question « quels collaborateurs d'un manager sont
 * facturables pour le mois (année, mois) ? ».
 *
 * Sans dépendance, pour être réutilisable sans cycle par :
 *  - le pricing (comptage pour le montant),
 *  - le récapitulatif (liste pour l'affichage),
 *  - le builder / le workflow (liste à figer dans le snapshot à l'émission).
 *
 * La règle métier vit sur User::isBillableForMonth(). Ce service ne fait
 * qu'itérer l'effectif géré par le manager et appliquer ce prédicat.
 */
final class BillableMembersResolver
{
    /**
     * @return list<User> les collaborateurs facturables, triés nom puis prénom
     */
    public function resolve(User $manager, int $year, int $month): array
    {
        $members = [];

        foreach ($manager->getMembers() as $member) {
            if (!$member instanceof User) {
                continue;
            }

            if ($member->isBillableForMonth($year, $month)) {
                $members[] = $member;
            }
        }

        usort(
            $members,
            static function (User $a, User $b): int {
                return [
                    mb_strtolower((string) $a->getLastName()),
                    mb_strtolower((string) $a->getFirstName()),
                ] <=> [
                    mb_strtolower((string) $b->getLastName()),
                    mb_strtolower((string) $b->getFirstName()),
                ];
            }
        );

        return $members;
    }

    public function count(User $manager, int $year, int $month): int
    {
        return count($this->resolve($manager, $year, $month));
    }

    /**
     * Snapshot sérialisable (JSON) des collaborateurs facturables, à figer
     * sur la facture au moment de l'émission. Volontairement plat et autonome :
     * il doit rester lisible même si une fiche est modifiée ou supprimée ensuite.
     *
     * @return list<array{id:int|null, firstName:string, lastName:string, email:string}>
     */
    public function snapshot(User $manager, int $year, int $month): array
    {
        return array_map(
            static fn (User $member): array => [
                'id' => $member->getId(),
                'firstName' => (string) $member->getFirstName(),
                'lastName' => (string) $member->getLastName(),
                'email' => (string) $member->getEmail(),
            ],
            $this->resolve($manager, $year, $month),
        );
    }
}
