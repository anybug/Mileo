<?php

namespace App\Controller\App\Filter;

use App\Entity\Report;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\ChoiceFilterType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Security;

class ReportYearFilterType extends AbstractType
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $periodData = $this->getPeriodsData();

        $resolver->setDefaults([
            'comparison_type_options' => [
                'type' => 'choice',
            ],
            'value_type' => ChoiceType::class,
            'value_type_options' => [
                'choices' => $periodData['choices'],

                /*
                 * Désactive les anciennes périodes pour les comptes gratuits.
                 */
                'choice_attr' => static function (
                    mixed $choice,
                    string $label,
                    mixed $value
                ) use ($periodData): array {
                    $isLocked = in_array(
                        (string) $value,
                        $periodData['locked_values'],
                        true
                    );

                    if (!$isLocked) {
                        return [];
                    }

                    return [
                        'disabled' => 'disabled',
                        'class' => 'tm-history-period-locked',
                        'title' => 'Cette période est disponible avec la version Pro.',
                    ];
                },

                'attr' => [
                    'class' => 'js-report-period-filter',
                ],
            ],
        ]);
    }

    public function getParent(): string
    {
        return ChoiceFilterType::class;
    }

    /**
     * @return array{
     *     choices: array<string, string>,
     *     locked_values: list<string>
     * }
     */
    private function getPeriodsData(): array
    {
        /** @var User|null $user */
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return [
                'choices' => [],
                'locked_values' => [],
            ];
        }

        $reports = $this->entityManager
            ->getRepository(Report::class)
            ->getReportsForUser();

        /*
         * La version gratuite donne accès aux deux dernières années glissantes.
         */
        $historyLimit = new \DateTimeImmutable('-2 years');
        $isFreeUser = !$user->hasValidSubscription();

        /*
         * Une seule entrée par période (indexée par sa valeur) : plusieurs
         * rapports partagent la même période fiscale. Une valeur en double
         * dans les choix fait basculer Symfony sur des valeurs numériques
         * (0, 1, 2…), ce qui invalide le filtre soumis et l'annule en silence
         * (toutes les années s'affichent alors).
         *
         * Une période n'est verrouillée que si AUCUN de ses rapports n'est
         * accessible : celle qui chevauche la limite des 2 ans reste ouverte.
         *
         * @var array<string, array{label: string, locked: bool}> $periods
         */
        $periods = [];

        foreach ($reports as $report) {
            $period = $user->generateBalancePeriodByReport($report);
            $value = $user->getFormattedBalancePeriod($period);

            $isLocked = $isFreeUser
                && $report->getEndDate() instanceof \DateTimeInterface
                && $report->getEndDate() < $historyLimit;

            if (!isset($periods[$value])) {
                $periods[$value] = [
                    'label' => $user->getTranslattedBalancePeriod($period),
                    'locked' => $isLocked,
                ];

                continue;
            }

            $periods[$value]['locked'] = $periods[$value]['locked'] && $isLocked;
        }

        $choices = [];
        $lockedValues = [];

        foreach ($periods as $value => $periodData) {
            $label = $periodData['label'];

            /*
             * On ajoute un cadenas dans le libellé pour que la limitation
             * soit visible même si le navigateur colore mal les <option>.
             */
            if ($periodData['locked']) {
                $label .= ' 🔒';
                $lockedValues[] = $value;
            }

            $choices[$label] = $value;
        }

        if ($choices === []) {
            $period = $user->getCurrentFiscalPeriod();

            $choices[
                $user->getTranslattedBalancePeriod($period)
            ] = $user->getFormattedBalancePeriod($period);
        }

        return [
            'choices' => $choices,
            'locked_values' => array_values(
                array_unique($lockedValues)
            ),
        ];
    }
}