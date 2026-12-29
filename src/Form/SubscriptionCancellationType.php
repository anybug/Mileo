<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Résiliation d'un abonnement sans échéance (Team) : saisie du dernier jour
 * d'accès, inclus.
 *
 * @extends AbstractType<array{lastDay: \DateTimeImmutable}>
 */
final class SubscriptionCancellationType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $today = new \DateTimeImmutable('today');

        $builder
            ->add('lastDay', DateType::class, [
                'label' => 'Dernier jour d’accès (inclus)',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => true,
                'constraints' => [
                    new NotBlank(
                        message: 'Le dernier jour d’accès est obligatoire.'
                    ),
                    new GreaterThanOrEqual(
                        value: $today,
                        message: 'Le dernier jour d’accès ne peut pas être dans le passé.'
                    ),
                ],
                'attr' => [
                    'min' => $today->format('Y-m-d'),
                ],
                'help' => 'Facturation mensuelle : toute période entamée est due. '
                    .'Par défaut, le dernier jour du mois en cours.',
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Confirmer la résiliation',
                'attr' => [
                    'class' => 'btn btn-danger',
                ],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            /*
             * Le formulaire retourne directement un tableau :
             * ['lastDay' => DateTimeImmutable]
             */
            'data_class' => null,
        ]);
    }
}
