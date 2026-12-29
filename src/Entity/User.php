<?php

namespace App\Entity;

use App\Entity\Subscription;
use App\Enum\CalendarSyncMode;
use App\Enum\PlanCode;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[UniqueEntity(fields: 'email', message: 'Cette adresse e-mail est déjà utilisée')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\Email(message: 'Adresse e-mail non valide')]
    private ?string $email = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $resetToken = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $last_login = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\Regex(pattern: '/^\S*(?=\S{7,})(?=\S*[a-z])(?=\S*[A-Z])(?=\S*[\d])\S*$/', message: 'Merci de saisir un mot de passe plus sécurisé')]
    private ?string $password = null;

    #[Assert\Regex(pattern: '/^\S*(?=\S{7,})(?=\S*[a-z])(?=\S*[A-Z])(?=\S*[\d])\S*$/', message: 'Merci de saisir un mot de passe plus sécurisé')]
    private ?string $plainPassword = null;
    
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $google_id = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $authProvider = 'local'; 

    #[Assert\EqualTo(propertyPath: 'password', message: 'Les mots de passe ne correspondent pas')]
    public ?string $confirm_password = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $first_name = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $last_name = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $post_code = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $company = null;

    #[ORM\Column(length: 14, nullable: true)]
    #[Assert\Regex(
        pattern: '/^\d{14}$/',
        message: 'Le numéro SIRET doit contenir exactement 14 chiffres.'
    )]
    private ?string $siret = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $balanceStartPeriod = null;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $workforceExitDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $workforceEntryDate = null;

    public mixed $captcha = null;

    /** @var Collection<int, Vehicule> */
    #[ORM\OneToMany(targetEntity: Vehicule::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    private Collection $vehicules;

    /** @var Collection<int, Report> */
    #[ORM\OneToMany(targetEntity: Report::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    private Collection $reports;

    #[ORM\OneToOne(targetEntity: Subscription::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    private ?Subscription $subscription = null;

    /** @var Collection<int, Order> */
    #[ORM\OneToMany(targetEntity: Order::class, mappedBy: 'user', cascade: ['persist'], orphanRemoval: false)]
    private Collection $orders;

    /** @var Collection<int, UserAddress> */
    #[ORM\OneToMany(targetEntity: UserAddress::class, mappedBy: 'user', orphanRemoval: true, cascade: ['persist', 'remove'])]
    private Collection $userAddresses;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: "members")]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $managedBy = null;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'managedBy')]
    private Collection $members;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $deleteToken = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $deleteTokenRequestedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $calendarUrl = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $calendarSynchronized = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $calendarUsername = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $calendarEncryptedPassword = null;

    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $referralCode = null;
    
    private ?string $plainCalendarPassword = null;

    const PERIOD_JANUARY = 'January';
    const PERIOD_FEBRUARY = 'February';
    const PERIOD_MARCH = 'March';
    const PERIOD_APRIL = 'April';
    const PERIOD_MAY = 'May';
    const PERIOD_JUNE = 'June';
    const PERIOD_JULY = 'July';
    const PERIOD_AUGUST = 'August';
    const PERIOD_SEPTEMBER = 'September';
    const PERIOD_OCTOBER = 'October';
    const PERIOD_NOVEMBER = 'November';
    const PERIOD_DECEMBER = 'December';

    /**
     * @return list<string>
     */
    public static function getBalanceStartPeriods(): array
    {
        return [
            self::PERIOD_JANUARY,
            self::PERIOD_FEBRUARY,
            self::PERIOD_MARCH,
            self::PERIOD_APRIL,
            self::PERIOD_MAY,
            self::PERIOD_JUNE,
            self::PERIOD_JULY,
            self::PERIOD_AUGUST,
            self::PERIOD_SEPTEMBER,
            self::PERIOD_OCTOBER,
            self::PERIOD_NOVEMBER,
            self::PERIOD_DECEMBER
        ];
    }

    public function __construct()
    {
        $this->vehicules = new ArrayCollection();
        $this->reports = new ArrayCollection();
        $this->orders = new ArrayCollection();
        $this->userAddresses = new ArrayCollection();
        $this->members = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }
    
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function getPlainPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPlainPassword(string $password): self
    {
        $this->plainPassword = $password;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->first_name;
    }

    public function setFirstName(?string $first_name): self
    {
        $this->first_name = $first_name;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->last_name;
    }

    public function setLastName(?string $last_name): self
    {
        $this->last_name = $last_name;

        return $this;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): self
    {
        $this->company = $company;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string>|null $roles
     */
    public function setRoles(?array $roles): self
    {
        $this->roles = $roles ?? [];

        return $this;
    }


    public function eraseCredentials(){}

    public function getSalt(): ?string
    {
        return null;
    }

    public function __toString()
    {
        return $this->getFirstName().' '.$this->getLastName();
    }

    /**
     * @return Collection<int, Vehicule>
     */
    public function getVehicules(): Collection
    {
        return $this->vehicules;
    }

    public function addVehicule(Vehicule $vehicule): self
    {
        if (!$this->vehicules->contains($vehicule)) {
            $this->vehicules[] = $vehicule;
            $vehicule->setUser($this);
        }

        return $this;
    }

    public function removeVehicule(Vehicule $vehicule): self
    {
        if ($this->vehicules->removeElement($vehicule)) {
            // set the owning side to null (unless already changed)
            if ($vehicule->getUser() === $this) {
                $vehicule->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Report>
     */
    public function getReports(): Collection
    {
        return $this->reports;
    }

    public function addReport(Report $report): self
    {
        if (!$this->reports->contains($report)) {
            $this->reports[] = $report;
            $report->setUser($this);
        }

        return $this;
    }

    public function removeReport(Report $report): self
    {
        if ($this->reports->removeElement($report)) {
            // set the owning side to null (unless already changed)
            if ($report->getUser() === $this) {
                $report->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Order>
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    public function addOrder(Order $order): self
    {
        if (!$this->orders->contains($order)) {
            $this->orders[] = $order;
            $order->setUser($this);
        }

        return $this;
    }

    public function removeOrder(Order $order): self
    {
        if ($this->orders->removeElement($order)) {
            // set the owning side to null (unless already changed)
            if ($order->getUser() === $this) {
                $order->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserAddress>
     */
    public function getUserAddresses(): Collection
    {
        $criteria = new Criteria();
        $criteria->orderBy(['name' => Criteria::ASC]);

        return $this->userAddresses->matching($criteria);
    }

    /**
     * @return array<string, string>
     */
    public function getFormattedUserAddresses(): array
    {
        $addresses = [];
        foreach ($this->getUserAddresses() as $address) {
            //$addresses[(string) $address->__toString()] = (string) $address->getAddress();
            $addresses[(string) trim($address->getName())] = (string) trim($address->__toStringForSelect());
        }
        return $addresses;
    }

    public function addUserAddress(UserAddress $userAddress): self
    {
        if (!$this->userAddresses->contains($userAddress)) {
            $this->userAddresses[] = $userAddress;
            $userAddress->setUser($this);
        }

        return $this;
    }

    public function removeUserAddress(UserAddress $userAddress): self
    {
        if ($this->userAddresses->removeElement($userAddress)) {
            // set the owning side to null (unless already changed)
            if ($userAddress->getUser() === $this) {
                $userAddress->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserAddress>
     */
    public function getGroupAddresses(): Collection
    {
        $addresses = $this->getManagedBy()->getUserAddresses();

        return $addresses;

    }

    /**
     * @return array<string, string>
     */
    public function getFormattedGroupAddresses(): array
    {
        return array_merge($this->getFormattedUserAddresses(), $this->getManagedBy()->getFormattedUserAddresses());
    }

    public function getLastReport(): Report|false
    {
        //tri par année
        $sort = new Criteria(null, ['validate_date' => Criteria::DESC]);

        $sortedReports = $this->getReports()->matching($sort);

        $report = $sortedReports->first();

        return $report;
        
    }

    public function getGoogleId(): ?string
    {
        return $this->google_id;
    }

    public function setGoogleId(string $google_id): self
    {
        $this->google_id = $google_id;

        return $this;
    }

    public function getDefaultVehicule(): Vehicule|false
    {
        foreach($this->getVehicules() as $v)
        {
            if($v->getIsDefault()){
                return $v;
            }
        }

        return false;
    }

    public function getBalanceStartPeriod(): ?string
    {
        return $this->balanceStartPeriod;
    }

    public function setBalanceStartPeriod(?string $balanceStartPeriod): self
    {
        $this->balanceStartPeriod = $balanceStartPeriod;

        return $this;
    }

    public function getBalanceEndPeriod(): ?string
    {
        $start = new \DateTime('first day of ' . $this->getBalanceStartPeriod() . ' 2000'); //astuce antibug: 2000 est une année bissextile
        $start->modify('+11 month');
        $end = $start->format('F');

        return $end;
    }

    /**
     * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable}
     */
    public function generateBalancePeriodByReport(Report $report): array
    {
        $startMonth = $this->getBalanceStartPeriod(); // ex: 'October'
        $reportDate = $report->getStartDate(); // DateTimeImmutable
    
        // Créer une date de début de période fiscale basée sur le mois de départ
        $fiscalStart = new \DateTimeImmutable('first day of ' . $startMonth . ' ' . $reportDate->format('Y'));
    
        // Si la date du rapport est antérieure à la date de début de la période fiscale, reculer d'un an
        if ($reportDate < $fiscalStart) {
            $fiscalStart = $fiscalStart->modify('-1 year');
        }
    
        // Définir la date de fin de la période fiscale (11 mois après le début)
        $fiscalEnd = $fiscalStart->modify('+11 months')->modify('last day of this month');
    
        return [
            'start' => $fiscalStart,
            'end' => $fiscalEnd,
        ];
    }

    /**
     * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable}
     */
    public function getCurrentFiscalPeriod(): ?array
    {
        $startMonth = $this->getBalanceStartPeriod(); // ex: "October"
        $now = new \DateTimeImmutable(); // Date actuelle
    
        // Construire la date de début de la période fiscale potentielle
        $fiscalStart = new \DateTimeImmutable('first day of ' . $startMonth . ' ' . $now->format('Y'));
    
        // Si on est avant le début de la période fiscale, alors on est encore dans la période précédente
        if ($now < $fiscalStart) {
            $fiscalStart = $fiscalStart->modify('-1 year');
        }
    
        $fiscalEnd = $fiscalStart->modify('+11 months')->modify('last day of this month');
    
        return [
            'start' => $fiscalStart,
            'end' => $fiscalEnd,
        ];
    }

    /**
     * @param array<string, \DateTimeInterface>|null $period
     */
    public function getFormattedBalancePeriod(?array $period = []): string|false
    {
        if($period){
            //$value = $period['startMonth'] ." ".$period['prevYear']." -> ".$period['endMonth']." ".$period['nextYear'];
            $value = $period['start']->format('M') ." ".$period['start']->format('Y')." -> ".$period['end']->format('M')." ".$period['end']->format('Y');
            return $value;
        }
        
        return false;
    }

    /**
     * @param array<string, \DateTimeInterface>|null $period
     */
    public function getTranslattedBalancePeriod(?array $period = []): string|false
    {
        if($period){
            $fmt = new \IntlDateFormatter(
                'fr_FR',
                \IntlDateFormatter::FULL,
                \IntlDateFormatter::FULL,
                'Europe/Paris',
                \IntlDateFormatter::GREGORIAN,
                'LLLL'
            );

            $startMonthFr = ucfirst($fmt->format(new \DateTime("first day of ".$period['start']->format('M'))));
            $lastMonthFr = ucfirst($fmt->format(new \DateTime("last day of ".$period['end']->format('M'))));

            $value = $startMonthFr ." ".$period['start']->format('Y')." -> ".$lastMonthFr." ".$period['end']->format('Y');

            return $value;
        }

        return false;
    }

    /*public function getBalancePeriodFilterKeyFromReport(?Report $report): ?string
    {
        $period = $this->generateBalancePeriodByReport($report) ?? $this->getCurrentFiscalPeriod();

        if (!$period) {
            return null;
        }

        // Exemple: '2023-10'
        return $period['start']->format('Y-m');
    }

    public function formatFiscalPeriodLabelFromKey(string $key): string
    {
        // $key = 'YYYY-MM'
        $fiscalStart = \DateTimeImmutable::createFromFormat('Y-m-d', $key . '-01');

        $fiscalEnd = $fiscalStart->modify('+11 months')->modify('last day of this month');

        return sprintf(
            '%s %d → %s %d',
            $fiscalStart->format('F'),
            $fiscalStart->format('Y'),
            $fiscalEnd->format('F'),
            $fiscalEnd->format('Y')
        );
    }*/


    public function hasCompletedStep2(): bool
    {
        if($this->getLastName() && $this->getFirstName() && $this->getBalanceStartPeriod()){
            return true;
        }

        return false;            
    }
    
    public function hasCompletedStep3(): bool
    {
        if($this->getDefaultVehicule()){
            return true;
        }

        return false;            
    }

    public function hasCompletedSetup(): bool
    {
        if($this->hasCompletedStep2() && $this->hasCompletedStep3()) {
            return true;
        }

        return false;
    }

    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    public function setSubscription(?Subscription $subscription): self
    {
        // Pas de "unset" du côté propriétaire : Subscription::$user est non nullable
        // (JoinColumn nullable: false), un abonnement ne peut exister sans utilisateur.

        // set the owning side of the relation if necessary
        if ($subscription !== null && $subscription->getUser() !== $this) {
            $subscription->setUser($this);
        }

        $this->subscription = $subscription;

        return $this;
    }

    /**
     * L'abonnement qui régit réellement l'utilisateur.
     *
     * `managedBy` porte l'encadrement (accès aux données) ; le financement
     * se lit sur l'existence d'un abonnement propre :
     *   1. abonnement propre valide (Pro, client Cabinet autonome) ;
     *   2. sinon abonnement du manager valide (Team, client Cabinet financé) ;
     *   3. sinon le moins mauvais disponible (propre, à défaut celui du manager),
     *      pour pouvoir afficher une échéance passée.
     *
     * Même ordre que PlanResolver, sans le repli FREE (qui exige le repository).
     */
    public function getEffectiveSubscription(): ?Subscription
    {
        $own = $this->subscription;

        if (null !== $own && $own->isValid()) {
            return $own;
        }

        $inherited = $this->managedBy?->getSubscription();

        if (null !== $inherited && $inherited->isValid()) {
            return $inherited;
        }

        return $own ?? $inherited;
    }

    /**
     * Les droits de l'utilisateur sont-ils financés par son manager ?
     * Vrai pour un collaborateur Team (sans abonnement propre) ou un client
     * Cabinet couvert par le cabinet ; faux pour un client Cabinet autonome
     * dont l'abonnement propre est en cours.
     */
    public function isFundedByManager(): bool
    {
        if (null === $this->managedBy) {
            return false;
        }

        return null === $this->subscription
            || $this->getEffectiveSubscription() !== $this->subscription;
    }

    /**
     * L'utilisateur détient-il un abonnement de structure (Team, Cabinet) ?
     * Un tel abonnement ne doit jamais être écrasé par un achat Pro.
     */
    public function holdsOrganizationSubscription(): bool
    {
        return in_array(
            $this->subscription?->getPlan()?->getCode(),
            [PlanCode::TEAM, PlanCode::CABINET],
            true
        );
    }

    /** Peut-il souscrire ou renouveler lui-même un abonnement Pro ? */
    public function canSubscribeToPro(): bool
    {
        return !$this->isFundedByManager()
            && !$this->holdsOrganizationSubscription();
    }

    public function hasValidSubscription(): bool
    {
        return $this->getEffectiveSubscription()?->isValid() ?? false;
    }

    public function hasExpiringSubscription(): bool
    {
        return (bool) $this->getEffectiveSubscription()?->isWarning();
    }

    public function getResetToken(): ?string
    {
        return $this->resetToken;
    }

    public function setResetToken(?string $resetToken): self
    {
        $this->resetToken = $resetToken;

        return $this;
    }

    public function getLastLogin(): ?\DateTimeInterface
    {
        return $this->last_login;
    }

    public function setLastLogin(\DateTimeInterface $last_login): self
    {
        $this->last_login = $last_login;

        return $this;
    }

    public function getAuthProvider(): ?string
    {
        return $this->authProvider;
    }

    public function setAuthProvider(string $authProvider): static
    {
        $this->authProvider = $authProvider;

        return $this;
    }

    public function getManagedBy(): ?self
    {
        return $this->managedBy;
    }

    public function setManagedBy(?self $managedBy): static
    {
        $this->managedBy = $managedBy;

        return $this;
    }

    public function getDeleteToken(): ?string
    {
        return $this->deleteToken;
    }

    public function setDeleteToken(?string $deleteToken): static
    {
        $this->deleteToken = $deleteToken;

        return $this;
    }

    public function getDeleteTokenRequestedAt(): ?\DateTimeImmutable
    {
        return $this->deleteTokenRequestedAt;
    }

    public function setDeleteTokenRequestedAt(?\DateTimeImmutable $deleteTokenRequestedAt): static
    {
        $this->deleteTokenRequestedAt = $deleteTokenRequestedAt;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function addMember(User $member): static
    {
        if (!$this->members->contains($member)) {
            $this->members->add($member);
            $member->setManagedBy($this);
        }

        return $this;
    }

    public function removeMember(User $member): static
    {
        if ($this->members->removeElement($member)) {
            // set the owning side to null (unless already changed)
            if ($member->getManagedBy() === $this) {
                $member->setManagedBy(null);
            }
        }

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    /**
     * @return list<UserAddress>
     */
    public function getAllFavoriteAddresses(): array
    {
        $all = [];

        // Mes adresses
        foreach ($this->getUserAddresses() as $ua) {
            $all[] = $ua;
        }

        // Si compte géré (équipe) : adresses du manager aussi
        if ($this->getManagedBy()) {
            foreach ($this->getManagedBy()->getUserAddresses() as $ua) {
                $all[] = $ua;
            }
        }

        return $all;
    }

    public function resolveFavoriteAddressName(?string $address): ?string
    {
        if (!$address) {
            return null;
        }

        $needle = self::normalizeAddressForCompare($address);
        if ($needle === '') {
            return null;
        }

        foreach ($this->getAllFavoriteAddresses() as $fav) {
            $favAddress = trim((string) $fav->getAddress());
            if ($favAddress === '') {
                continue;
            }

            $hay = self::normalizeAddressForCompare($favAddress);

            // Match strict après normalisation
            if ($hay === $needle) {
                return $fav->getName();
            }

            // Match “souple” (utile quand Google ajoute/retire des détails)
            // Exemple: "12 rue X, 75000 Paris" vs "12 rue X, Paris"
            if (strlen($hay) >= 8 && (str_contains($needle, $hay) || str_contains($hay, $needle))) {
                return $fav->getName();
            }
        }

        return null;
    }

    private static function normalizeAddressForCompare(string $s): string
    {
        $s = trim(mb_strtolower($s));

        // Retire les accents si possible (ext-intl souvent présente sur Symfony)
        if (class_exists(\Transliterator::class)) {
            $tr = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC;');
            if ($tr) {
                $s = $tr->transliterate($s);
            }
        } else {
            $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
            $s = mb_strtolower($s);
        }

        // Harmonise ponctuation / espaces
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s);

        return trim($s);
    }

    public function getReportForTravelDate(\DateTimeInterface $date): ?Report
    {
        foreach ($this->getReports() as $r) {
            if ($r->getStartDate() <= $date && $r->getEndDate() >= $date) {
                return $r;
            }
        }

        return null;
    }
    
    public function getCalendarUrl(): ?string
    {
        return $this->calendarUrl;
    }

    public function setCalendarUrl(?string $calendarUrl): static
    {
        $this->calendarUrl = $calendarUrl;

        return $this;
    }

    public function getCalendarUsername(): ?string
    {
        return $this->calendarUsername;
    }

    public function setCalendarUsername(?string $calendarUsername): static
    {
        $this->calendarUsername = $calendarUsername;

        return $this;
    }

    public function getCalendarEncryptedPassword(): ?string
    {
        return $this->calendarEncryptedPassword;
    }

    public function setCalendarEncryptedPassword(?string $calendarEncryptedPassword): static
    {
        $this->calendarEncryptedPassword = $calendarEncryptedPassword;

        return $this;
    }

    public function getPlainCalendarPassword(): ?string
    {
        return $this->plainCalendarPassword;
    }

    public function setPlainCalendarPassword(?string $plainCalendarPassword): static
    {
        $this->plainCalendarPassword = $plainCalendarPassword;

        return $this;
    }

    public function hasCalendarSync(): bool
    {
        return !empty($this->calendarUrl);
    }

    public function usesCaldavSync(): bool
    {
        return !empty($this->calendarUrl)
            && (
                !empty($this->calendarUsername)
                || !empty($this->calendarEncryptedPassword)
                || !empty($this->plainCalendarPassword)
            );
    }

    public function usesIcsSync(): bool
    {
        return !empty($this->calendarUrl)
            && !$this->usesCaldavSync();
    }

    public function getCalendarSyncTypeLabel(): string
    {
        if (!$this->hasCalendarSync()) {
            return 'Aucune synchronisation';
        }

        if ($this->usesCaldavSync()) {
            return 'CalDAV';
        }

        return 'URL ICS';
    }

    public function isCalendarSynchronized(): ?bool
    {
        return $this->calendarSynchronized;
    }

    public function setCalendarSynchronized(bool $calendarSynchronized): static
    {
        $this->calendarSynchronized = $calendarSynchronized;

        return $this;
    }

    public function canAddVehicule(): bool
    {
        return $this->hasValidSubscription() || count($this->getVehicules()) < 1;
    }

    public function canAddAddress(): bool
    {
        return $this->hasValidSubscription() || count($this->getUserAddresses()) < 3;
    }

    public function canUseAssistant(): bool
    {
        return $this->hasValidSubscription();
    }

    public function hasInvoices(): bool
    {
        foreach($this->getOrders() as $order)
        {
            if($order->getInvoice())
            {
                return true;
            }
        }

        return false;
    }

    public function getSubscriptionPlanName(): ?string
    {
        return $this->subscription?->getPlan()?->getName();
    }

    public function getSubscriptionStartDate(): ?\DateTimeImmutable
    {
        return $this->subscription?->getSubscriptionStart();
    }

    public function getSubscriptionEndDate(): ?\DateTimeImmutable
    {
        return $this->subscription?->getSubscriptionEnd();
    }

    /** Libellé d'échéance de l'abonnement propre (listes admin). */
    public function getSubscriptionStatusLabel(): string
    {
        $subscription = $this->subscription;

        if (null === $subscription) {
            return '—';
        }

        if ($subscription->isOpenEnded()) {
            return 'Sans échéance';
        }

        $lastDay = $subscription->getLastAccessDay()?->format('d/m/Y');

        return $subscription->isValid()
            ? sprintf('Résilié, accès jusqu’au %s', $lastDay)
            : sprintf('Terminé le %s', $lastDay);
    }

    public function getMonthlyCollaboratorsCount(
        ?\DateTimeInterface $date = null
    ): int {
        return $this->members
            ->filter(
                static fn (self $member): bool =>
                    $member->isInWorkforceAt($date)
            )
            ->count();
    }

    /**
     * @return Collection<int, User>
     */
    public function getActiveMembers(
        ?\DateTimeInterface $date = null
    ): Collection {
        return $this->members
            ->filter(
                static fn (self $member): bool =>
                    $member->isInWorkforceAt($date)
            );
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    public function setSiret(?string $siret): static
    {
        $this->siret = $siret;

        return $this;
    }

    public function getWorkforceExitDate(): ?\DateTimeImmutable
    {
        return $this->workforceExitDate;
    }

    public function setWorkforceExitDate(?\DateTimeImmutable $workforceExitDate): static
    {
        $this->workforceExitDate = $workforceExitDate;

        return $this;
    }

    public function hasLeftWorkforce(): bool
    {
        return null !== $this->workforceExitDate;
    }

    public function canManageIkReports(): bool
    {
        return true === $this->isActive()
            && null === $this->getWorkforceExitDate();
    }

    public function leaveWorkforce(
        \DateTimeImmutable $workforceExitDate
    ): static {
        $this->workforceExitDate = $workforceExitDate;

        /*
         * Invariant du domaine : sortir de l'effectif coupe l'accès.
         * La dépendance est à sens unique (couper l'accès ne sort pas
         * de l'effectif), donc elle ne vit QUE ici.
         */
        $this->active = false;

        return $this;
    }

    /**
     * Date d'entrée dans l'effectif à retenir pour les bornes de période :
     * la date saisie si elle existe, sinon la date de création de la fiche
     * (fallback : une fiche ne peut pas exister avant que la personne soit
     * saisissable). Normalisée à minuit.
     */
    public function getWorkforceEntryReference(): ?\DateTimeImmutable
    {
        $entry = $this->workforceEntryDate ?? $this->createdAt;

        return $entry instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($entry)->setTime(0, 0)
            : null;
    }

    /**
     * Appartenance à l'effectif à une date donnée.
     *
     * Ne dépend PAS de `active` (qui ne gouverne que la connexion) :
     * la facturation lit les dates d'effectif, l'authentification lit `active`.
     * Respecte la borne d'entrée (fallback création) et la borne de sortie.
     */
    public function isInWorkforceAt(
        ?\DateTimeInterface $date = null
    ): bool {
        $referenceDate = (null !== $date
            ? \DateTimeImmutable::createFromInterface($date)
            : new \DateTimeImmutable('today'))->setTime(0, 0);

        $entry = $this->getWorkforceEntryReference();

        if (null !== $entry && $entry > $referenceDate) {
            return false;
        }

        return null === $this->workforceExitDate
            || $this->workforceExitDate >= $referenceDate;
    }

    /**
     * Le collaborateur est-il facturable pour le mois (année, mois) ?
     *
     * Base de facturation du modèle Team : on compte les collaborateurs
     * présents dans l'effectif au cours du mois. « Toute période entamée
     * est due » → chevauchement avec le mois, borné par l'entrée et la sortie.
     * Indépendant de `active`.
     */
    public function isBillableForMonth(int $year, int $month): bool
    {
        $firstDay = (new \DateTimeImmutable(
            sprintf('%04d-%02d-01', $year, $month)
        ))->setTime(0, 0);

        $lastDay = $firstDay
            ->modify('last day of this month')
            ->setTime(23, 59, 59);

        $entry = $this->getWorkforceEntryReference();

        // Pas encore entré à la fin du mois → non facturable.
        if (null !== $entry && $entry > $lastDay) {
            return false;
        }

        // Entré, et pas sorti avant le début du mois → mois entamé, donc dû.
        return null === $this->workforceExitDate
            || $this->workforceExitDate >= $firstDay;
    }

    public function isInWorkforce(): bool
    {
        return null === $this->workforceExitDate;
    }

    public function getReferralCode(): ?string
    {
        return $this->referralCode;
    }

    public function setReferralCode(?string $referralCode): static
    {
        $this->referralCode = $referralCode;

        return $this;
    }

    public function hasAlreadySubscribedToPro(): bool
    {
        foreach ($this->getOrders() as $order) {
            if (
                $order->getPlan()?->getCode() === \App\Enum\PlanCode::PRO
                && $order->getStatus() === 'paid'
            ) {
                return true;
            }
        }

        return false;
    }

    public function canUseReferralCode(): bool
    {
        return !$this->hasAlreadySubscribedToPro();
    }

    public function getWorkforceEntryDate(): ?\DateTimeImmutable
    {
        return $this->workforceEntryDate;
    }

    public function setWorkforceEntryDate(?\DateTimeImmutable $workforceEntryDate): static
    {
        $this->workforceEntryDate = $workforceEntryDate;

        return $this;
    }

    /**
     * @return Collection<int, Report>
     */
    public function getLastReports(): Collection
    {
        $criteria = Criteria::create()
            ->orderBy(['start_date' => Criteria::DESC])
            ->setMaxResults(5);

        return $this->reports->matching($criteria);
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getPostCode(): ?string
    {
        return $this->post_code;
    }

    public function setPostCode(?string $post_code): static
    {
        $this->post_code = $post_code;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }
}

