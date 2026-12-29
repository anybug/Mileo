<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Subscription;
use App\Enum\PlanCode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rattrapage du passage à l'abonnement Team hérité et sans échéance.
 *
 *  1. Supprime les copies d'abonnement Team des collaborateurs (créées par
 *     l'ancien TeamUserCrudController::copySubscriptionFromManager) : leurs
 *     droits viennent désormais de l'abonnement du manager.
 *     Un abonnement Pro acheté par un collaborateur n'est pas touché.
 *  2. Rend sans échéance les abonnements Team des managers encore en cours.
 *     Les abonnements Team déjà terminés sont laissés tels quels (listés) :
 *     les réactiver est une décision commerciale, via l'admin.
 *
 * Par défaut : simulation. --force pour écrire en base.
 */
#[AsCommand(
    name: 'app:subscription:normalize-team',
    description: 'Supprime les copies d’abonnement Team des collaborateurs et rend les abonnements Team en cours sans échéance.'
)]
final class NormalizeTeamSubscriptionsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'force',
            null,
            InputOption::VALUE_NONE,
            'Écrire en base (sinon simulation).'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $now = new \DateTimeImmutable();

        /** @var list<Subscription> $teamSubscriptions */
        $teamSubscriptions = $this->entityManager->createQueryBuilder()
            ->select('s, u, p')
            ->from(Subscription::class, 's')
            ->innerJoin('s.user', 'u')
            ->innerJoin('s.plan', 'p')
            ->andWhere('p.code = :team')
            ->setParameter('team', PlanCode::TEAM)
            ->orderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();

        $copies = [];
        $toOpen = [];
        $ended = [];

        foreach ($teamSubscriptions as $subscription) {
            $user = $subscription->getUser();

            if (null !== $user?->getManagedBy()) {
                $copies[] = $subscription;
            } elseif ($subscription->isOpenEnded()) {
                continue;
            } elseif ($subscription->isValid($now)) {
                $toOpen[] = $subscription;
            } else {
                $ended[] = $subscription;
            }
        }

        $io->section(sprintf('1. Copies Team de collaborateurs à supprimer : %d', count($copies)));
        $io->table(
            ['Abonnement', 'Collaborateur', 'Manager', 'Fin de la copie'],
            array_map(static fn (Subscription $s): array => [
                $s->getId(),
                $s->getUser()?->getEmail(),
                $s->getUser()?->getManagedBy()?->getEmail(),
                $s->getSubscriptionEnd()?->format('Y-m-d') ?? '—',
            ], $copies)
        );

        $io->section(sprintf('2. Abonnements Team en cours à rendre sans échéance : %d', count($toOpen)));
        $io->table(
            ['Abonnement', 'Manager', 'Fin actuelle'],
            array_map(static fn (Subscription $s): array => [
                $s->getId(),
                $s->getUser()?->getEmail(),
                $s->getSubscriptionEnd()?->format('Y-m-d'),
            ], $toOpen)
        );

        if ([] !== $ended) {
            $io->warning(sprintf(
                '%d abonnement(s) Team déjà terminé(s), non modifié(s) — à réactiver depuis l’admin si besoin : %s',
                count($ended),
                implode(', ', array_map(
                    static fn (Subscription $s): string => sprintf(
                        '%s (fin %s)',
                        $s->getUser()?->getEmail(),
                        $s->getSubscriptionEnd()?->format('Y-m-d')
                    ),
                    $ended
                ))
            ));
        }

        if (!$force) {
            $io->note('Simulation : rien n’a été écrit. Relancer avec --force pour appliquer.');

            return Command::SUCCESS;
        }

        foreach ($copies as $subscription) {
            $subscription->getUser()?->setSubscription(null);
            $this->entityManager->remove($subscription);
        }

        foreach ($toOpen as $subscription) {
            $subscription->reactivate();
        }

        $this->entityManager->flush();

        $io->success(sprintf(
            '%d copie(s) supprimée(s), %d abonnement(s) Team rendu(s) sans échéance.',
            count($copies),
            count($toOpen)
        ));

        return Command::SUCCESS;
    }
}
