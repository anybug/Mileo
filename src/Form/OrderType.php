<?php

namespace App\Form;

use App\Entity\Order;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

class OrderType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('billingName', null, [
                'label' => 'Nom ou organisme',
                'required' => true,
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])
            ->add('billingAddress', null, [
                'label' => 'Adresse',
                'required' => true,
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])
            ->add('billingPostcode', TextType::class, [
                'label' => 'Code postal',
                'required' => true,
                'attr' => [
                    'class' => 'form-control-lg',
                    'inputmode' => 'numeric',
                    'maxlength' => 5,
                    'pattern' => '[0-9]{5}',
                ],
                'constraints' => [
                    new Regex(
                        pattern: '/^\d{5}$/',
                        message: 'Le code postal doit comporter 5 chiffres.',
                    ),
                ],
            ])
            ->add('billingCity', null, [
                'label' => 'Ville',
                'required' => true,
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])
            // Non mappé : le SIRET est porté par le compte (User::$siret),
            // repris lors de l'émission de la facture.
            ->add('siret', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'SIRET',
                'data' => $options['siret'],
                'help' => 'Requis par la législation de la facturation électronique',
                'attr' => [
                    'class' => 'form-control-lg',
                    'inputmode' => 'numeric',
                    'maxlength' => 17,
                ],
                'constraints' => [
                    new Regex(
                        pattern: '/^\d{14}$/',
                        message: 'Le numéro SIRET doit contenir exactement 14 chiffres.',
                    ),
                ],
            ]);

        // Tolère la saisie avec espaces (« 123 456 789 00012 »).
        $builder->get('siret')->addModelTransformer(new CallbackTransformer(
            static fn (?string $value): ?string => $value,
            static fn (?string $value): ?string => $value === null ? null : (preg_replace('/\s+/', '', $value) ?: null),
        ));

        if ($options['allow_referral_code']) {
            $builder->add('referralCode', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Code de parrainage',
                'attr' => [
                    'class' => 'form-control-lg',
                    'placeholder' => 'Saisissez votre code de parrainage',
                    'data-referral-target' => 'input',
                ],
                'help' => 'Validez votre code avant de passer au paiement.',
            ]);
        }

        $builder->add('submit', SubmitType::class, [
            'label' => 'Passer au paiement',
            'attr' => [
                'class' => 'btn-primary p-2',
            ],
        ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Order::class,
            'allow_referral_code' => false,
            'siret' => null,
        ]);

        $resolver->setAllowedTypes('siret', ['null', 'string']);

        $resolver->setAllowedTypes(
            'allow_referral_code',
            'bool'
        );
    }
}
