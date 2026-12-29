<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Enum\PlanCode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use App\Entity\Subscription;
use App\Form\SubscriptionCancellationType;
use App\Repository\PlanRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class UserTeamCrudController extends AbstractCrudController
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
        private PlanRepository $planRepository,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityPermission('ROLE_ADMIN')
            ->setPageTitle(Crud::PAGE_INDEX, 'Team users');
    }

    public function configureActions(Actions $actions): Actions
    {
        $impersonate = Action::new('impersonate', 'Se connecter', 'fa-solid fa-person-walking-arrow-right')
            ->linkToUrl(function (User $user) {
                return $this->generateUrl('app', [
                    '_switch_user' => $user->getEmail(),
                ]);
            });

        $cancelSubscription = Action::new(
            'cancelSubscription',
            'Résilier l’abonnement',
            'fa-solid fa-ban'
        )
            ->linkToCrudAction('cancelSubscription')
            ->asDangerAction()
            ->displayIf(static fn (User $user): bool =>
                (bool) $user->getSubscription()?->isOpenEnded()
            );

        $reactivateSubscription = Action::new(
            'reactivateSubscription',
            'Annuler la résiliation',
            'fa-solid fa-rotate-left'
        )
            ->linkToCrudAction('reactivateSubscription')
            ->addCssClass('btn btn-success')
            ->askConfirmation(
                'L’abonnement Team redeviendra actif sans échéance, y compris s’il a déjà pris fin. Continuer ?',
                'Réactiver'
            )
            ->displayIf(static fn (User $user): bool =>
                null !== $user->getSubscription()
                && !$user->getSubscription()->isOpenEnded()
            );

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::DETAIL, static fn (Action $action) => $action
                ->setLabel('View profile')
                ->setIcon('fa-solid fa-eye')
            )
            ->add(Crud::PAGE_INDEX, $impersonate)
            ->add(Crud::PAGE_DETAIL, $cancelSubscription)
            ->add(Crud::PAGE_DETAIL, $reactivateSubscription);
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->innerJoin('entity.subscription', 'subscription')
            ->innerJoin('subscription.plan', 'plan')
            ->andWhere('plan.code = :planCode')
            ->andWhere('entity.managedBy IS NULL')
            ->setParameter('planCode', PlanCode::TEAM);
    }

    public function configureFields(string $pageName): iterable
    {
        if ($pageName === Crud::PAGE_INDEX) {
            yield IdField::new('id')->hideOnForm();
            yield Field::new('first_name', 'First name');
            yield Field::new('last_name', 'Last name');
            yield EmailField::new('email', 'E-mail address');
            yield IntegerField::new('monthlyCollaboratorsCount', 'Team members')
                ->setTextAlign('center');
            yield TextField::new('subscriptionStatusLabel', 'Subscription');
            yield DateTimeField::new('last_login', 'Last login');
            yield BooleanField::new('is_active', 'Profile enabled');

            return;
        }

        if ($pageName === Crud::PAGE_DETAIL) {
            yield FormField::addTab('Profile', 'fa-solid fa-user');

            yield FormField::addColumn('col-12 col-xl-6');

            yield FormField::addFieldset('Personal information')
                ->setIcon('fa-solid fa-id-card');

            yield IdField::new('id');
            yield Field::new('first_name', 'First name');
            yield Field::new('last_name', 'Last name');
            yield TextField::new('company', 'Company');
            yield EmailField::new('email', 'E-mail address');
            yield BooleanField::new('is_active', 'Profile enabled');

            yield FormField::addFieldset('Coordonnées de facturation')
                ->setIcon('fa-solid fa-file-invoice');

            yield TextField::new('siret', 'SIRET');
            yield TextareaField::new('address', 'Address');
            yield TextField::new('post_code', 'Post Code');
            yield TextField::new('city', 'City');

            yield FormField::addColumn('col-12 col-xl-6');

            yield FormField::addFieldset('Subscription')
                ->setIcon('fa-solid fa-file-invoice-dollar');

            yield DateTimeField::new('subscriptionStartDate', 'Subscription start');
            yield TextField::new('subscriptionStatusLabel', 'Subscription end');
            yield IntegerField::new('monthlyCollaboratorsCount', 'Active members this month');

            yield FormField::addTab('Summary', 'fa fa-chart-column');
            yield FormField::addColumn(12);

            yield CollectionField::new('members', false)
                ->setTemplatePath('Admin/UserManager/team_members.html.twig');

            return;
        }

        if ($pageName === Crud::PAGE_NEW || $pageName === Crud::PAGE_EDIT) {
            yield FormField::addColumn(6);
            yield FormField::addFieldset('Personal information')
                ->setIcon('fa fa-id-card');

            yield Field::new('first_name', 'First name')
                ->setFormTypeOptions(['required' => true])
                ->setColumns(6);

            yield Field::new('last_name', 'Last name')
                ->setFormTypeOptions(['required' => true])
                ->setColumns(6);

            yield TextField::new('company', 'Company');
            yield TextField::new('siret', 'SIRET')
                ->setHelp('Requis par la législation de la facturation électronique');
            yield TextareaField::new('address', 'Address')->setNumOfRows(2);
            yield TextField::new('post_code', 'Post Code')->setColumns(4);
            yield TextField::new('city', 'City')->setColumns(8);

            yield ChoiceField::new('balanceStartPeriod', 'Balance start period')
                ->setColumns('col-12')
                ->setChoices([
                    'January' => 'January',
                    'February' => 'February',
                    'March' => 'March',
                    'April' => 'April',
                    'May' => 'May',
                    'June' => 'June',
                    'July' => 'July',
                    'August' => 'August',
                    'September' => 'September',
                    'October' => 'October',
                    'November' => 'November',
                    'December' => 'December',
                ]);

            yield FormField::addColumn(6);
            yield FormField::addFieldset('Profile')
                ->setIcon('fa fa-user');

            yield Field::new('email', 'E-mail address')
                ->setHelp('The email address is used as the username to sign in to the platform');

            yield Field::new('plainPassword', 'Password')
                ->setFormType(RepeatedType::class)
                ->setFormTypeOptions([
                    'required' => $pageName === Crud::PAGE_NEW,
                    'type' => PasswordType::class,
                    'first_options' => [
                        'label' => 'Password',
                    ],
                    'second_options' => [
                        'label' => 'Password (confirmation)',
                    ],
                    'invalid_message' => 'The passwords do not match',
                ]);

            yield BooleanField::new('is_active', 'Profile enabled')
                ->setHelp('When disabled, the user cannot sign in to the platform');
        }
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            parent::persistEntity($entityManager, $entityInstance);

            return;
        }

        $this->encodePassword($entityInstance);
        $entityInstance->setRoles(['ROLE_MANAGER']);

        $teamPlan = $this->planRepository->findByCode(PlanCode::TEAM);

        if (null === $teamPlan) {
            throw new \LogicException('The TEAM plan could not be found.');
        }

        // Team : abonnement sans échéance, actif jusqu'à résiliation.
        $subscription = new Subscription();
        $subscription
            ->setUser($entityInstance)
            ->setPlan($teamPlan)
            ->setSubscriptionStart(new \DateTimeImmutable('today'))
            ->setSubscriptionEnd(null);

        $entityInstance->setSubscription($subscription);

        parent::persistEntity($entityManager, $entityInstance);

        $entityManager->persist($subscription);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->encodePassword($entityInstance);

        parent::updateEntity($entityManager, $entityInstance);
    }

    #[AdminRoute(
        path: '/{entityId}/resilier-abonnement',
        name: 'cancel_team_subscription'
    )]
    public function cancelSubscription(Request $request): Response
    {
        $manager = $this->findTeamHolder($request);
        $subscription = $manager->getSubscription();

        if (null === $subscription || !$subscription->isOpenEnded()) {
            $this->addFlash('warning', 'Cet abonnement est déjà résilié.');

            return $this->redirectToManagerDetail($manager);
        }

        $form = $this->createForm(
            SubscriptionCancellationType::class,
            ['lastDay' => new \DateTimeImmutable('last day of this month')],
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{lastDay: \DateTimeImmutable} $data */
            $data = $form->getData();

            $subscription->cancel($data['lastDay']);
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                sprintf(
                    'Abonnement Team de %s résilié : accès jusqu’au %s inclus.',
                    (string) $manager,
                    $data['lastDay']->format('d/m/Y')
                )
            );

            return $this->redirectToManagerDetail($manager);
        }

        return $this->render('Admin/UserManager/cancel_subscription.html.twig', [
            'manager' => $manager,
            'form' => $form,
        ]);
    }

    #[AdminRoute(
        path: '/{entityId}/reactiver-abonnement',
        name: 'reactivate_team_subscription'
    )]
    public function reactivateSubscription(Request $request): Response
    {
        $manager = $this->findTeamHolder($request);
        $subscription = $manager->getSubscription();

        if (null === $subscription || $subscription->isOpenEnded()) {
            $this->addFlash('warning', 'Cet abonnement n’est pas résilié.');

            return $this->redirectToManagerDetail($manager);
        }

        $subscription->reactivate();
        $this->entityManager->flush();

        $this->addFlash(
            'success',
            sprintf('Abonnement Team de %s réactivé, sans échéance.', (string) $manager)
        );

        return $this->redirectToManagerDetail($manager);
    }

    private function findTeamHolder(Request $request): User
    {
        $entityId = $request->attributes->get('entityId')
            ?? $request->query->get('entityId');

        if (!is_scalar($entityId) || !ctype_digit((string) $entityId)) {
            throw $this->createNotFoundException('Identifiant du manager invalide.');
        }

        $manager = $this->entityManager
            ->getRepository(User::class)
            ->find((int) $entityId);

        if (
            !$manager instanceof User
            || null !== $manager->getManagedBy()
            || PlanCode::TEAM !== $manager->getSubscription()?->getPlan()?->getCode()
        ) {
            throw $this->createNotFoundException('Titulaire d’abonnement Team introuvable.');
        }

        return $manager;
    }

    private function redirectToManagerDetail(User $manager): Response
    {
        return $this->redirect(
            (clone $this->adminUrlGenerator)
                ->unsetAll()
                ->setController(self::class)
                ->setAction(Crud::PAGE_DETAIL)
                ->setEntityId($manager->getId())
                ->generateUrl()
        );
    }

    private function encodePassword(User $user): void
    {
        if (null !== $user->getPlainPassword()) {
            $user->setPassword(
                $this->passwordHasher->hashPassword($user, $user->getPlainPassword()),
            );
        }
    }
}
