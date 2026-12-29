<?php

namespace App\Controller\App;

use App\Controller\App\CalendarUserCrudController;
use App\Dto\CalendarConnectionData;
use App\Entity\Order;
use App\Entity\Plan;
use App\Entity\Referral;
use App\Entity\User;
use App\Enum\PlanCode;
use App\Form\CalendarConnectionType;
use App\Form\OrderType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Orm\EntityRepository as EasyAdminEntityRep;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;


class UserAppCrudController extends AbstractCrudController
{

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher, 
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) 
    {}
    
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $qb = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $qb->andWhere('entity.id = (:user)');
        $qb->setParameter('user', $this->getUser()->getId());

        return $qb;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
        ->setSearchFields(null)
        ->overrideTemplate('crud/index', 'App/Profile/index.html.twig')
        ->setPageTitle(Crud::PAGE_EDIT, 'Modifier mon profil')
        ->overrideTemplate('crud/edit', 'App/advanced_edit.html.twig')
        ->overrideTemplate('crud/new', 'App/advanced_new.html.twig')
        ->addFormTheme('@EasyAdmin/crud/form_theme.html.twig')
        ;
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_CONTINUE)
            ->disable(Action::NEW)
            ->disable(Action::DELETE);
    }

    public function edit(AdminContext $context)
    {
        $user = $context->getEntity()->getInstance();
        $currentUser = $this->getUser();

        if ($user !== $currentUser) {
            throw new AccessDeniedHttpException();
        }

        return parent::edit($context);
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        /* should not be called from here */
        $this->encodePassword($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }
    
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            parent::updateEntity($entityManager, $entityInstance);
            return;
        }

        $this->encodePassword($entityInstance);

        parent::updateEntity($entityManager, $entityInstance);
    }
    
    private function encodePassword(User $user): void
    {
        if ($user->getPlainPassword() != null) {
            $hash = $this->passwordHasher->hashPassword($user, $user->getPlainPassword());
            $user->setPassword($hash);
        }
    }
    
    public function configureFields(string $pageName): iterable
    {
        yield FormField::addColumn(6);
        yield FormField::addFieldset('Coordonnées')->setIcon('fa fa-id-card');
        yield Field::new('first_name')
            ->setFormTypeOptions([
                'required' => true,
                ])
            ->setColumns(6);
        yield Field::new('last_name')
            ->setFormTypeOptions([
                'required' => true,
            ])
            ->setColumns(6);

        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if ($currentUser->isFundedByManager()) {
            /*
             * Collaborateur Team / client Cabinet financé : il ne paie rien,
             * les factures portent les coordonnées du manager. La raison sociale
             * est synchronisée depuis le manager (ManagerProfileCrudController),
             * donc affichée en lecture seule ; un champ désactivé ignore
             * toute valeur soumise.
             */
            yield TextField::new('company')
                ->setDisabled()
                ->setHelp(sprintf('Gérée par %s.', (string) $currentUser->getManagedBy()));
        } else {
            yield TextField::new('company');
            yield TextField::new('siret')->setHelp('Requis par la législation de la facturation électronique');
            yield TextareaField::new('address')->setNumOfRows(2);
            yield TextField::new('post_code')->setColumns(4);
            yield TextField::new('city')->setColumns(8);
        }

        yield FormField::addColumn(6);
        yield FormField::addFieldset('Identifiants')->setIcon('fa fa-user');
        if($this->getUser()->getGoogleId())
        {
            yield Field::new('email', 'E-mail address')->setFormTypeOptions([
                'attr' => ['readonly' => true],
                'mapped' => false,
                'data' => $this->getUser()->getUserIdentifier(),
                'help' => 'Vous ne pouvez pas modifier votre adresse e-mail car vous êtes connecté via Google'
            ]);
        }else{
            yield Field::new('email', 'E-mail address');  
        }
        yield Field::new('plainPassword')
            ->setFormType(RepeatedType::class)
            ->setFormTypeOptions([
                'required' =>  false,
                'options' => [
                    'attr' => ['autocomplete' => 'off']
                ],
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Password'],
                'second_options' => ['label' => 'Password (confirmation)'],
                'invalid_message' => 'Les mots de passe ne correspondent pas.'
            ]);     

        
        yield FormField::addFieldset('Paramètres')->setIcon('fa fa-cog');    
        

        yield ChoiceField::new('balanceStartPeriod')
            ->setChoices(function (){
                return ['Janvier' => 'January','Février' => 'February','Mars' => 'March','Avril' => 'April','Mai' => "May",'Juin' => 'June','Juillet' => 'July','Août' => 'August','Septembre' => 'September','Octobre' => "October",'Novembre' => 'November','Décembre' => "December"];}
            )
            ->setRequired(true)
            ->setHelp($this->getUser()->getReports() ? 'Attention: vous avez déjà créé des rapports ! Les calculs étant basés sur une année fiscale, modifier la période rendra le montant des rapports annuels passés invalide.' : '')
        ;

 

    }
    
    public function subscriptionForm(
        Request $request,
        EntityManagerInterface $manager
    ) {
        /** @var User $user */
        $user = $this->getUser();

        /*
         * Collaborateur Team / client Cabinet financé : l'accès dépend du
         * manager. Titulaire Team / Cabinet : un achat Pro écraserait son plan.
         * Le bouton est masqué dans le profil, mais l'URL reste joignable.
         */
        if (!$user->canSubscribeToPro()) {
            $this->addFlash(
                'warning',
                $user->isFundedByManager()
                    ? 'Votre accès Mileo est fourni par votre responsable : contactez-le pour toute question sur l’abonnement.'
                    : 'Votre abonnement est géré par l’équipe Mileo : contactez-nous pour toute modification.'
            );

            return $this->redirect(
                (clone $this->adminUrlGenerator)
                    ->unsetAll()
                    ->setController(self::class)
                    ->setAction(Action::INDEX)
                    ->generateUrl()
            );
        }

        $order = new Order();

        $plan = $manager
            ->getRepository(Plan::class)
            ->findByCode(PlanCode::PRO);

        $isFirstProSubscription = !$user->hasAlreadySubscribedToPro();

        $order->setPlan($plan);

        $order->setBillingName(
            $user->getCompany() ?? $user->__toString()
        );

        // Pré-remplissage avec l'adresse du profil (synchronisée lors d'une commande précédente)
        if ($user->getAddress()) {
            $order->setBillingAddress($user->getAddress());
        }
        if ($user->getPostCode()) {
            $order->setBillingPostcode($user->getPostCode());
        }
        if ($user->getCity()) {
            $order->setBillingCity($user->getCity());
        }


        $order->setUser($user);
        $order->setPlan($plan);
        $order->setProductName($plan->getName());
        $order->setProductDescription($plan->getBillingDetails());
        $order->setTotalHt($plan->getPricePerYear());
        $order->calculateVatAmount();
        $order->setStatus('new');

        $form = $this->createForm(
            OrderType::class,
            $order,
            [
                'allow_referral_code' => $isFirstProSubscription,
                'siret' => $user->getSiret(),
            ]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $sponsor = null;

            if ($isFirstProSubscription && $form->has('referralCode')) {
                $referralCode = strtoupper(trim(
                    (string) $form->get('referralCode')->getData()
                ));

                if ($referralCode !== '') {
                    $sponsor = $manager
                        ->getRepository(User::class)
                        ->findOneBy([
                            'referralCode' => $referralCode,
                        ]);

                    if (!$sponsor) {
                        $form->get('referralCode')->addError(
                            new FormError(
                                'Ce code de parrainage est invalide.'
                            )
                        );
                    } elseif ($sponsor === $user) {
                        $form->get('referralCode')->addError(
                            new FormError(
                                'Vous ne pouvez pas utiliser votre propre code de parrainage.'
                            )
                        );
                    } elseif (!$sponsor->hasValidSubscription()) {
                        $form->get('referralCode')->addError(
                            new FormError(
                                'Ce code de parrainage n’est plus actif.'
                            )
                        );
                    }

                    if (!$form->isValid()) {
                        return $this->render(
                            'App/Profile/order.html.twig',
                            [
                                'form' => $form,
                                'plan' => $plan,
                                'isFirstProSubscription' => $isFirstProSubscription,
                            ]
                        );
                    }
                }
            }

            $order->setReferralSponsor($sponsor);
            $order->setStatus('pending');

            // Le SIRET est conservé sur le compte (utilisé par la facture)
            $user->setSiret($form->get('siret')->getData());

            $manager->persist($order);
            $manager->flush();



            return $this->redirectToRoute(
                'payum_prepare_payment',
                [
                    'order_id' => $order->getId(),
                ]
            );
        }

        return $this->render(
            'App/Profile/order.html.twig',
            [
                'form' => $form,
                'plan' => $plan,
                'isFirstProSubscription' => $isFirstProSubscription,
            ]
        );
    }

    public function requestDeleteMe(
        Request $request,
        EntityManagerInterface $em,
        MailerInterface $mailer,
        UrlGeneratorInterface $urlGenerator,
        CsrfTokenManagerInterface $csrf
    ): RedirectResponse {
        /** @var User|null $user */
        $user = $this->getUser();
        if (!$user) {
            throw new AccessDeniedException();
        }

        // CSRF (simple)
        $submittedToken = (string) $request->request->get('_token');
        if (!$csrf->isTokenValid(new CsrfToken('delete_me', $submittedToken))) {
            throw new AccessDeniedException('CSRF invalide');
        }

        // Génère / remplace un token (valable 24h par ex.)
        $token = bin2hex(random_bytes(32));
        $user->setDeleteToken($token);
        $user->setDeleteTokenRequestedAt(new \DateTimeImmutable());

        $em->persist($user);
        $em->flush();

        $confirmUrl = $urlGenerator->generate(
            'app_confirm_delete_me',
            ['token' => $token],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $email = (new TemplatedEmail())
            ->to($user->getEmail())
            ->bcc($_ENV['ADMIN_EMAIL'])
            ->subject('Demande de suppression de votre compte Mileo')
            ->htmlTemplate('Emails/delete_account_confirm.html.twig')
            ->context([
                'user' => $user,
                'confirmUrl' => $confirmUrl,
                'validHours' => 24,
            ]);

        $mailer->send($email);

        $this->addFlash('info', 'Un email de confirmation de vient de vous être envoyé.');
        return $this->redirect($this->adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->setEntityId($user->getId())->generateUrl());
    }

    #[Route('/dashboard/delete-account/confirm/{token}', name: 'app_confirm_delete_me', methods: ['GET'])]
    public function confirmDeleteMe(
        string $token,
        EntityManagerInterface $em,
        TokenStorageInterface $tokenStorage,
        SessionInterface $session,
        MailerInterface $mailer
    ): Response {
        /** @var User|null $user */
        $user = $em->getRepository(User::class)->findOneBy(['deleteToken' => $token]);

        if (!$user || !$user->getDeleteTokenRequestedAt()) {
            return new Response('Lien invalide.', 404);
        }

        // Expiration 24h
        $expiresAt = $user->getDeleteTokenRequestedAt()->modify('+24 hours');
        if (new \DateTimeImmutable() > $expiresAt) {
            return new Response('Lien expiré.', 410);
        }

        // IMPORTANT: détacher les orders AVANT suppression user
        foreach ($user->getOrders() as $order) {
            $order->setUser(null);
            $em->persist($order);
        }

        // Nettoyage token
        $user->setDeleteToken(null);
        $user->setDeleteTokenRequestedAt(null);

        $userEmail = (string) $user->getEmail();

        $mailer->send(
            (new TemplatedEmail())
                ->bcc($_ENV['ADMIN_EMAIL'])
                ->to($userEmail)
                ->subject('Votre compte Mileo a bien été supprimé')
                ->htmlTemplate('Emails/account_deleted.html.twig')
                ->context([
                    'user' => $user,
                    'userEmail' => $userEmail,
                ])
        );

        $referralRepository = $em->getRepository(Referral::class);

        // L'utilisateur est filleul
        $referralAsReferredUser = $referralRepository->findOneBy([
            'referredUser' => $user,
        ]);

        if ($referralAsReferredUser !== null) {
            $em->remove($referralAsReferredUser);
        }

        // L'utilisateur est parrain
        $referralsAsSponsor = $referralRepository->findBy([
            'sponsor' => $user,
        ]);

        foreach ($referralsAsSponsor as $referral) {
            $em->remove($referral);
        }

        // Suppression user (cascade sur vehicules/reports etc, mais PAS orders)
        $em->remove($user);
        $em->flush();

        $tokenStorage->setToken(null);
        $session->invalidate();

        $this->addFlash('info', 'Votre compte Mileo a bien été supprimé.');

        return $this->redirectToRoute('security_login');
    }

    public function configureResponseParameters(KeyValueStore $parameters): KeyValueStore
    {
        $parameters = parent::configureResponseParameters($parameters);

        if ($parameters->get('pageName') !== Crud::PAGE_INDEX) {
            return $parameters;
        }

        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $parameters;
        }

        $calendarData = new CalendarConnectionData();
        $calendarData->calendarUrl = $user->getCalendarUrl();
        $calendarData->calendarUsername = $user->getCalendarUsername();

        $calendarValidationUrl = $this->adminUrlGenerator
            ->setController(CalendarUserCrudController::class)
            ->setAction('validateCalendarUrl')
            ->setEntityId($user->getId())
            ->generateUrl();

        $calendarForm = $this->createForm(CalendarConnectionType::class, $calendarData, [
            'show_url' => true,
            'calendar_validation_url' => $calendarValidationUrl,
            'has_saved_password' => !empty($user->getCalendarEncryptedPassword()),
            'credentials_required' => false,
        ]);

        $parameters->set('calendarForm', $calendarForm->createView());
        $parameters->set('calendarValidationUrl', $calendarValidationUrl);
        $parameters->set('hasSavedCalendar', !empty($user->getCalendarUrl()));

        return $parameters;
    }

    #[Route(
        '/dashboard/referral/validate',
        name: 'app_validate_referral_code',
        methods: ['POST']
    )]
    public function validateReferralCode(
        Request $request,
        EntityManagerInterface $manager
    ): JsonResponse {
        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user) {
            return $this->json([
                'valid' => false,
                'message' => 'Utilisateur non connecté.',
            ], 401);
        }

        if (!$user->canUseReferralCode()) {
            return $this->json([
                'valid' => false,
                'message' => 'Vous ne pouvez plus utiliser de code de parrainage.',
            ], 400);
        }

        $data = json_decode(
            $request->getContent(),
            true
        );

        $code = strtoupper(trim(
            (string) ($data['code'] ?? '')
        ));

        if ($code === '') {
            return $this->json([
                'valid' => false,
                'message' => 'Veuillez saisir un code de parrainage.',
            ], 400);
        }

        $sponsor = $manager
            ->getRepository(User::class)
            ->findOneBy([
                'referralCode' => $code,
            ]);

        if (!$sponsor) {
            return $this->json([
                'valid' => false,
                'message' => 'Ce code de parrainage est invalide.',
            ], 404);
        }

        if ($sponsor === $user) {
            return $this->json([
                'valid' => false,
                'message' => 'Vous ne pouvez pas utiliser votre propre code.',
            ], 400);
        }

        if (!$sponsor->hasValidSubscription()) {
            return $this->json([
                'valid' => false,
                'message' => 'Ce code de parrainage n’est plus actif.',
            ], 400);
        }

        return $this->json([
            'valid' => true,
            'message' => 'Code de parrainage valide.',
        ]);
    }
}
