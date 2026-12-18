<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Invoice;
use App\Entity\Order;
use App\Service\Billing\Document\InvoiceBuyerFreezer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rattrapage : fige les coordonnées client des factures Pro émises avant
 * l'introduction de Invoice::buyerSnapshot.
 *
 * L'adresse provient de la commande (saisie au moment de l'achat, donc fiable) ;
 * l'e-mail et le SIRET sont ceux du compte au moment de l'exécution.
 * Les factures Team ne sont pas traitées : le profil du manager a pu changer
 * depuis l'envoi, le Factur-X envoyé reste la référence.
 */
#[AsCommand(
    name: 'app:billing:freeze-order-invoice-buyers',
    description: 'Fige les coordonnées client des factures Pro qui ne le sont pas encore.'
)]
final class FreezeOrderInvoiceBuyersCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvoiceBuyerFreezer $buyerFreezer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche ce qui serait figé sans rien enregistrer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        /** @var list<Order> $orders */
        $orders = $this->entityManager->createQueryBuilder()
            ->select('o', 'i', 'u')
            ->from(Order::class, 'o')
            ->innerJoin('o.invoice', 'i')
            ->leftJoin('o.user', 'u')
            ->where('i.type = :type OR i.type IS NULL')
            ->andWhere('i.buyerSnapshot IS NULL')
            ->setParameter('type', Invoice::TYPE_ORDER)
            ->orderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        if ($orders === []) {
            $io->success('Aucune facture Pro à figer.');

            return Command::SUCCESS;
        }

        $rows = [];
        $incomplete = 0;

        foreach ($orders as $order) {
            $invoice = $order->getInvoice();
            $buyer = $this->buyerFreezer->buyerForOrder($order);

            if ($buyer->address === '' || $buyer->postalCodeAndCity() === '') {
                $incomplete++;
            }

            $rows[] = [
                $invoice->getNum() ?? '—',
                $buyer->name,
                trim($buyer->address.' '.$buyer->postalCodeAndCity()) ?: '(aucune adresse)',
                $buyer->siret ?: '—',
            ];

            if (!$dryRun) {
                $this->buyerFreezer->freezeForOrder($invoice, $order);
            }
        }

        $io->table(['Facture', 'Client', 'Adresse', 'SIRET'], $rows);

        if ($incomplete > 0) {
            $io->warning(sprintf('%d facture(s) figée(s) sans adresse complète.', $incomplete));
        }

        if ($dryRun) {
            $io->note(sprintf('%d facture(s) seraient figées (dry-run : rien n’a été enregistré).', count($rows)));

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d facture(s) Pro figée(s).', count($rows)));

        return Command::SUCCESS;
    }
}
