<?php

namespace App\EventListener;

use App\Entity\Order;
use App\Entity\User;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

class OrderListener
{
    public function __construct(
        private MailerInterface $mailer
    ) {}

    public function prePersist(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof Order) {
            return;
        }

        $this->syncUserAddressFromOrder($entity);
    }

    public function postPersist(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if($entity instanceof Order)
        {
            if ($entity->getStatus() == Order::STATUS_PAID) {
                $this->mailConfirmation($args);
            }

        }
    }
    
    public function postUpdate(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof Order) {
            return;
        }

        $entityManager = $args->getObjectManager();
        $changeSet = $entityManager
            ->getUnitOfWork()
            ->getEntityChangeSet($entity);

        if (!isset($changeSet['status'])) {
            return;
        }

        [$oldStatus, $newStatus] = $changeSet['status'];

        if (
            $newStatus === Order::STATUS_PAID
            && $oldStatus !== Order::STATUS_PAID
        ) {
            $this->mailConfirmation($args);
        }
    }

    /**
     * Copie l'adresse de facturation de la commande dans le profil utilisateur,
     * uniquement si le profil n'a encore aucune adresse (les trois champs sont
     * copiés ensemble pour éviter une adresse incohérente).
     * Appelé en prePersist : les modifications du User sont prises en compte
     * par le flush qui suit.
     */
    private function syncUserAddressFromOrder(Order $order): void
    {
        $user = $order->getUser();

        if (!$user instanceof User) {
            return;
        }

        $isBlank = static fn (?string $value): bool => trim((string) $value) === '';

        if (!$isBlank($user->getAddress())
            || !$isBlank($user->getPostCode())
            || !$isBlank($user->getCity())
        ) {
            return;
        }

        if ($isBlank($order->getBillingAddress())
            || $isBlank($order->getBillingPostcode())
            || $isBlank($order->getBillingCity())
        ) {
            return;
        }

        $user
            ->setAddress(trim($order->getBillingAddress()))
            ->setPostCode(trim($order->getBillingPostcode()))
            ->setCity(trim($order->getBillingCity()));
    }

    public function mailConfirmation(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof Order) {
            return;
        }

        $user = $entity->getUser();

        if ($user === null) {
            return;
        }

        $email = (new TemplatedEmail())
            ->to(new Address($user->getEmail()))
            ->subject('Votre abonnement Mileo')
            ->htmlTemplate('Emails/order.html.twig')
            ->context([
                'order' => $entity,
            ]);

        if (!empty($_ENV['ADMIN_EMAIL'])) {
            $email->addBcc(
                new Address($_ENV['ADMIN_EMAIL'])
            );
        }

        $this->mailer->send($email);
    }

}
