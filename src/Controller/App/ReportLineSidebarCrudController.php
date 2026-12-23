<?php

namespace App\Controller\App;

use App\Controller\App\ReportAppCrudController;
use App\Entity\Report;
use App\Entity\ReportLine;
use App\Entity\UserAddress;
use App\Entity\Vehicule;
use App\Service\ReportService;
use App\Validator\Constraints\DateRange;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\HiddenField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @extends AbstractCrudController<ReportLine>
 */
class ReportLineSidebarCrudController extends AbstractCrudController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AdminUrlGenerator $adminUrlGenerator,
        private ReportService $reportService,
    ) {}

    public static function getEntityFqcn(): string
    {
        return ReportLine::class;
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addHtmlContentToBody(
            sprintf(
                '<script async defer src="https://maps.googleapis.com/maps/api/js?key=%s&libraries=places"></script>',
                $_ENV['GOOGLE_MAPS_API_KEY']
            ))
        ;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Trajet')
            ->setEntityLabelInPlural('Trajets')
            ->setPageTitle(Crud::PAGE_NEW, $this->getNewPageTitle())
            ->setPageTitle(Crud::PAGE_EDIT, fn (ReportLine $line) => sprintf('Modifier le trajet du %s', $line->getTravelDate()?->format('d/m/Y')))
            ->overrideTemplate('layout', 'App/ea_content_only.html.twig')
            ->overrideTemplate('crud/edit', 'App/advanced_edit.html.twig')
            ->overrideTemplate('crud/new', 'App/advanced_new.html.twig');
    }

    /**
     * Titre de la page "new" selon l'action d'origine : ajout simple, duplication
     * à l'identique (sourceId) ou trajet suivant en partant de l'arrivée (sourceId + fromEnd).
     * EasyAdmin ne fournit pas l'entité au titre de la page "new" : on lit la requête.
     */
    private function getNewPageTitle(): string
    {
        $request = $this->container->get('request_stack')->getCurrentRequest();
        $sourceId = $request?->query->getInt('sourceId', 0) ?? 0;

        if ($sourceId <= 0) {
            return 'Ajouter un trajet';
        }

        $source = $this->entityManager->getRepository(ReportLine::class)->find($sourceId);

        // contrôle d'accès effectué dans createEntity() : ici on se contente d'un titre neutre
        if (!$source instanceof ReportLine || $source->getReport()?->getUser() !== $this->getUser()) {
            return 'Ajouter un trajet';
        }

        $sourceDate = $source->getTravelDate()?->format('d/m/Y') ?? '';

        if ($request->query->getInt('fromEnd', 0) > 0) {
            return sprintf('Saisir le trajet suivant celui du %s', $sourceDate);
        }

        return sprintf('Dupliquer le trajet du %s', $sourceDate);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::INDEX)
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_CONTINUE)
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER);
    }

    public function createEntity(string $entityFqcn)
    {
        $request = $this->getContext()->getRequest();
        $reportId = $request->query->getInt('reportId', 0);
        $sourceId = $request->query->getInt('sourceId', 0);
        $fromEnd = $request->query->getInt('fromEnd', 0);

        if ($sourceId > 0) {
            $source = $this->entityManager->getRepository(ReportLine::class)->find($sourceId);

            if (!$source || $source->getReport()?->getUser() !== $this->getUser()) {
                throw new AccessDeniedHttpException();
            }

            $entity = clone $source;
            $entity->resetId();

            if ($reportId > 0) {
                $report = $this->entityManager->getRepository(Report::class)->find($reportId);

                if ($report && $report->getUser() === $this->getUser()) {
                    $entity->setReport($report);
                }
            }

            if ($fromEnd > 0) {
                $entity->setStartAdress((string) $source->getEndAdress());
                $entity->setEndAdress('');
                $entity->setIsReturn(false);
                $entity->setKm(0);
                $entity->setKmTotal(0);
                $entity->setAmount('0');
            }

            return $entity;
        }

        $entity = new $entityFqcn();

        $currentUser = $this->getUser();
        $defaultVehicule = $currentUser instanceof \App\Entity\User ? $currentUser->getDefaultVehicule() : null;
        if ($defaultVehicule) {
            $entity->setVehicule($defaultVehicule);
            $entity->setScale($defaultVehicule->getScale());
        }

        if ($reportId > 0) {
            $report = $this->entityManager->getRepository(Report::class)->find($reportId);

            if ($report && $report->getUser() === $this->getUser()) {
                $entity->setReport($report);
                $startDate = $report->getStartDate();
                if ($startDate) {
                    $entity->setTravelDate(\DateTimeImmutable::createFromInterface($startDate));
                }
            }
        }

        if (!$entity->getTravelDate()) {
            $entity->setTravelDate(new \DateTimeImmutable());
        }

        return $entity;
    }

    public function edit(AdminContext $context)
    {
        /** @var ReportLine $reportLine */
        $reportLine = $context->getEntity()->getInstance();

        if ($reportLine->getReport()?->getUser() !== $this->getUser()) {
            throw new AccessDeniedHttpException();
        }

        return parent::edit($context);
    }

    public function configureFields(string $pageName): iterable
    {
        $currentUser = $this->getUser();

        if (!$currentUser instanceof \App\Entity\User) {
            throw new AccessDeniedHttpException();
        }

        $defaultVehicule = $currentUser->getDefaultVehicule();
        $isFreeUser = !$currentUser->hasValidSubscription();
        $addressOwner = $currentUser->getManagedBy() ?? $currentUser;

        $defaultUserAddress = $this->entityManager
            ->getRepository(UserAddress::class)
            ->findOneBy([
                'user' => $addressOwner,
                'is_default' => true,
            ]);

        $defaultStartAddress = trim(
            (string) ($defaultUserAddress?->getAddress() ?? '')
        );

        if ('' === $defaultStartAddress) {
            $defaultStartAddress = null;
        }

        $startAddressHelp = '
            Saisissez une adresse ou
            <a href="#" class="popup-fav-start">
                sélectionnez adresse récurrente <i class="fa fa-map-marker-alt"></i>
            </a>
        ';

        if (null !== $defaultStartAddress) {
            $startAddressHelp .= sprintf(
                '
                <span class="mx-1">ou</span>
                <a
                    href="#"
                    class="js-use-default-start"
                    data-default-address="%s"
                >
                    utilisez adresse par défaut
                    <i class="fa-solid fa-house"></i>
                </a>
                ',
                htmlspecialchars(
                    $defaultStartAddress,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                )
            );
        }

        $endAddressHelp = '
            Saisissez une adresse ou
            <a href="#" class="popup-fav-end">
                sélectionnez adresse récurrente <i class="fa fa-map-marker-alt"></i>
            </a>
        ';

        $reportLine = $this->getContext()->getEntity()->getInstance();
        $report = $reportLine->getReport();

        yield FormField::addFieldset()->setCssClass('mb-0');
        yield DateField::new('travel_date', 'Date')
            ->onlyOnForms()
            ->setFormTypeOptions([
                'widget' => 'single_text',
                'html5' => true,
                'constraints' => [
                    new DateRange([
                        'minDate' => $report->getStartDate()->format('Y-m-d'),
                        'maxDate' => $report->getEndDate()->format('Y-m-d'),
                        'message' => 'La date du trajet doit être bornée au mois du rapport.',
                    ]),
                ],
                'attr' => ['min' => $report->getStartDate()->format('Y-m-d'), 'max' => $report->getEndDate()->format('Y-m-d')],
            ])->setColumns('col');

        //yield FormField::addColumn('col-md-6 col-xs-12');
        yield AssociationField::new('vehicule', 'Véhicule')
            ->setFormTypeOptions([
                'query_builder' => static function (EntityRepository $repository) use (
                    $currentUser,
                    $defaultVehicule,
                    $isFreeUser
                ): QueryBuilder {
                    $queryBuilder = $repository
                        ->createQueryBuilder('v')
                        ->andWhere('v.user = :user')
                        ->setParameter('user', $currentUser)
                        ->orderBy('v.is_default', 'DESC')
                        ->addOrderBy('v.id', 'ASC');

                    if ($isFreeUser) {
                        if (!$defaultVehicule instanceof Vehicule) {
                            $queryBuilder->andWhere('1 = 0');
                        } else {
                            $queryBuilder
                                ->andWhere('v = :defaultVehicule')
                                ->setParameter(
                                    'defaultVehicule',
                                    $defaultVehicule
                                );
                        }
                    }

                    return $queryBuilder;
                },
                'attr' => [
                    'class' => 'report_vehicule',
                ],
            ])
            ->setTemplateName('crud/field/generic')
            ->setHelp($isFreeUser && count($currentUser->getVehicules())>1 ? 'Seul le véhicule par défaut est disponible' : '')
            ->setColumns('col')
            ;

        yield FormField::addRow();
        yield FormField::addFieldset('Travel information')->setIcon('fa fa-car')->setCssClass('mb-0');

        yield TextField::new('startAdress', 'Départ')
            ->setFormTypeOptions([
                'attr' => [
                    'class' => 'autocomplete lines_start',
                ],
                'help_html' => true,
                'help' => $startAddressHelp,
            ])
            ->setColumns('col-12 col-md-6')
            ->onlyOnForms();

        yield TextField::new('endAdress', 'Arrivée')
            ->setFormTypeOptions([
                'attr' => [
                    'class' => 'autocomplete lines_end',
                ],
                'help_html' => true,
                'help' => $endAddressHelp,
            ])
            ->setColumns('col-12 col-md-6')
            ->onlyOnForms();

       yield HiddenField::new('km','Distance (km)')
            ->setFormTypeOptions(['attr' => ['readonly'=> true, 'class' => 'report_km bg-light not-allowed']])
            ->onlyOnForms()
            //->setColumns('col-sm-4 col-lg-3 col-xxl-2')
            ;
            
        yield IntegerField::new('km_total','Distance (km)')
            ->setFormTypeOptions(['attr' => ['readonly'=> true, 'class' => 'report_km_total bg-light']])
            ->setColumns('col-sm-4 col-lg-3 col-xxl-2')
            ->hideOnIndex()
            ;

        yield BooleanField::new('is_return','Aller retour')
            ->setFormTypeOptions([
                'attr' => ['class'=>'report_is_return'],
                'row_attr' => ['class' => 'report_is_return-widget']
            ])
            ->onlyOnForms()
            //->renderAsSwitch(false)
            ->setColumns('col-sm-8 col-lg-9 col-xxl-10')
        ;

        yield TextareaField::new('comment', 'Motif du déplacement')
            ->setFormTypeOptions([
                'required' => true,
                'attr' => [
                    'placeholder' => 'Saisissez une courte description qui justifie ce trajet',
                    'class' => 'report_lines_comment',
                    'rows' => 2
                ],
            ]);

        yield FormField::addRow();
        yield FormField::addFieldset('Estimation')->setIcon('fa fa-coins');    

        yield NumberField::new('amount', 'Montant estimé')
            ->setFormTypeOptions([
                'attr' => ['readonly' => true, 'class' => 'report_amount bg-light'],
            ]);
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {

        $this->validateSelectedVehicule($entityInstance);

        $this->attachReportIfNeeded($entityInstance);

        parent::persistEntity($entityManager, $entityInstance);

        if ($entityInstance->getReport()) {
            $this->reportService->refreshReport($entityInstance->getReport());
        }
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {

        $this->validateSelectedVehicule($entityInstance);

        $this->attachReportIfNeeded($entityInstance);

        parent::updateEntity($entityManager, $entityInstance);

        if ($entityInstance->getReport()) {
            $this->reportService->refreshReport($entityInstance->getReport());
        }
    }

    private function attachReportIfNeeded(ReportLine $entityInstance): void
    {
        if ($entityInstance->getReport()) {
            return;
        }

        $user = $entityInstance->getVehicule()?->getUser();
        if (!$user) {
            return;
        }

        $travelDate = $entityInstance->getTravelDate();
        if (!$travelDate) {
            return;
        }

        $report = $user->getReportForTravelDate($travelDate);

        if ($report === null) {
            $report = new Report();
            $report->setUser($user);

            $startMonth = \DateTime::createFromFormat('Y-m-d', $entityInstance->getTravelDate()->format('Y-m-d'));
            $startMonth->modify('first day of this month');

            $endMonth = \DateTime::createFromFormat('Y-m-d', $entityInstance->getTravelDate()->format('Y-m-d'));
            $endMonth->modify('last day of this month');

            $report->setStartDate($startMonth);
            $report->setEndDate($endMonth);
            $report->addLine($entityInstance);
        } else {
            $entityInstance->setReport($report);
        }
    }

    /**
     * @param AdminContext<ReportLine> $context
     */
    protected function getRedirectResponseAfterSave(AdminContext $context, string $action): RedirectResponse
    {
        $entity = $context->getEntity()->getInstance();
        $report = $entity->getReport();

        return $this->redirect(
            $this->adminUrlGenerator
                ->setController(ReportAppCrudController::class)
                ->setAction(Action::EDIT)
                ->setEntityId($report->getId())
                ->generateUrl()
        );
    }

    /**
     * Estimation du montant d'un trajet, appelée en AJAX par le formulaire de trajet
     * (panneau latéral et saisie des trajets dans l'édition d'un rapport).
     */
    #[Route('/dashboard/report-line/amount', name: 'app_report_line_amount', methods: ['GET'])]
    public function amountAjax(Request $request): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof \App\Entity\User) {
            throw new AccessDeniedHttpException();
        }

        // valeur transmise par le JS : peut valoir '', 'undefined', 'NaN', 'null'…
        $distance = $request->query->get('distance');
        $vehicule = $this->entityManager
            ->getRepository(Vehicule::class)
            ->find($request->query->getInt('vehicule'));

        if (
            !$vehicule instanceof Vehicule
            || $vehicule->getUser() !== $user
            || !is_numeric($distance)
        ) {
            return new JsonResponse(['amount' => null]);
        }

        $report = null;
        $reportId = $request->query->getInt('report_id');
        $reportLineId = $request->query->getInt('report_line_id');

        if ($reportId > 0) {
            $report = $this->entityManager->getRepository(Report::class)->find($reportId);
        } elseif ($reportLineId > 0) {
            $report = $this->entityManager->getRepository(ReportLine::class)->find($reportLineId)?->getReport();
        }

        // barème déjà attribué à ce véhicule pour ce rapport, sinon barème du véhicule
        $scale = null;

        if ($report !== null && $report->getUser() === $user) {
            foreach ($report->getVehiculesReports() as $vr) {
                if ($vr->getVehicule() === $vehicule) {
                    $scale = $vr->getScale();
                    break;
                }
            }
        }

        $previewLine = new ReportLine();
        $previewLine->setScale($scale ?? $vehicule->getScale());
        $previewLine->setKmTotal((int) round((float) $distance));
        $previewLine->calculateAmount();

        return new JsonResponse([
            'amount' => number_format((float) $previewLine->getAmount(), 2, '.', ''),
        ]);
    }

    /**
     * Liste des adresses favorites, chargée en AJAX par favoriteModal() (assets/script.js).
     * Membre d'une équipe : ses adresses puis celles de son manager.
     */
    #[Route('/dashboard/report-line/favorite-addresses', name: 'app_report_line_favorite_addresses', methods: ['GET', 'POST'])]
    public function favoriteAddressesAjax(): Response
    {
        $user = $this->getUser();

        if (!$user instanceof \App\Entity\User) {
            throw new AccessDeniedHttpException();
        }

        $owners = array_filter([$user, $user->getManagedBy()]);

        /** @var array<string, array{value: string, motif: string}> $choices */
        $choices = [];

        foreach ($owners as $owner) {
            foreach ($owner->getUserAddresses() as $userAddress) {
                if ('' === trim((string) $userAddress->getAddress())) {
                    continue;
                }

                $choices[trim((string) $userAddress->getName())] = [
                    'value' => trim((string) $userAddress->__toStringForSelect()),
                    'motif' => (string) ($userAddress->getReason() ?? ''),
                ];
            }
        }

        return $this->render('App/ReportLine/_favorite_choices.html.twig', [
            'choices' => $choices,
        ]);
    }

    #[Route('/app/report-line/{id}/delete', name: 'app_report_line_delete', methods: ['POST'])]
    public function deleteReportLineAjax(ReportLine $reportLine, Request $request): JsonResponse
    {
        $currentUser = $this->getUser();
        if (
            !$currentUser instanceof \App\Entity\User
            || $reportLine->getReport()?->getUser()?->getId() !== $currentUser->getId()
        ) {
            throw new AccessDeniedHttpException();
        }

        if (!$this->isCsrfTokenValid('delete' . $reportLine->getId(), $request->request->get('_token'))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 400);
        }

        $report = $reportLine->getReport();

        $this->entityManager->remove($reportLine);
        $this->entityManager->flush();

        if ($report) {
            $this->reportService->refreshReport($report);
        }

        return new JsonResponse(['success' => true]);
    }

    private function validateSelectedVehicule(
        ReportLine $reportLine
    ): void {
        $user = $this->getUser();

        if (!$user instanceof \App\Entity\User) {
            throw new AccessDeniedHttpException();
        }

        $vehicule = $reportLine->getVehicule();

        if (
            !$vehicule instanceof Vehicule
            || $vehicule->getUser() !== $user
        ) {
            throw new AccessDeniedHttpException(
                'Le véhicule sélectionné est invalide.'
            );
        }

        /*
        * Pour un compte gratuit, seul le véhicule par défaut
        * peut être utilisé dans un trajet.
        */
        if (!$user->hasValidSubscription()) {
            $defaultVehicule = $user->getDefaultVehicule();

            if (
                !$defaultVehicule instanceof Vehicule
                || $vehicule !== $defaultVehicule
            ) {
                throw new AccessDeniedHttpException(
                    'La version gratuite permet uniquement d’utiliser le véhicule par défaut.'
                );
            }
        }
    }
}