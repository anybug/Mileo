<?php

namespace App\Entity;

use App\Repository\ReportLineRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity(repositoryClass: ReportLineRepository::class)]
class ReportLine
{
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Report::class, inversedBy: 'lines', cascade: ['persist'])]
    private ?Report $report = null;

    #[ORM\JoinColumn(nullable: false)]
    #[ORM\ManyToOne(targetEntity: Vehicule::class, inversedBy: 'reportlines')]
    private ?Vehicule $vehicule = null;

    private ?Scale $scale = null;

    private mixed $favories = null;

    #[ORM\Column(type: 'date')]
    #[Assert\NotBlank]
    #[Assert\Type('\DateTimeInterface')]
    private ?\DateTimeInterface $travel_date = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    private ?string $startAdress = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    private ?string $endAdress = null;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    private ?int $km = null;

    #[ORM\Column(type: 'boolean')]
    private ?bool $is_return = null;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    private ?int $km_total = null;
    
    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    #[Assert\NotBlank]
    private ?string $amount = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank]
    private ?string $comment = null;
    
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReport(): ?Report
    {
        return $this->report;
    }

    public function setReport(?Report $report): self
    {
        $this->report = $report;

        return $this;
    }

    public function getStartAdress(): ?string
    {
        return $this->startAdress;
    }

    public function setStartAdress(string $startAdress): self
    {
        $this->startAdress = $startAdress;

        return $this;
    }

    public function getEndAdress(): ?string
    {
        return $this->endAdress;
    }

    public function setEndAdress(string $endAdress): self
    {
        $this->endAdress = $endAdress;

        return $this;
    }

    public function getKm(): ?int
    {
        return $this->km;
    }

    public function setKm(int $km): self
    {
        $this->km = $km;

        return $this;
    }

    public function getIsReturn(): ?bool
    {
        return $this->is_return;
    }

    public function setIsReturn(bool $is_return): self
    {
        $this->is_return = $is_return;

        return $this;
    }

    public function getKmTotal(): ?int
    {
        return $this->km_total;
    }

    public function setKmTotal(int $km_total): self
    {
        $this->km_total = $km_total;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): self
    {
        $this->comment = self::sanitizeText($comment);

        return $this;
    }

    public function getVehicule(): ?Vehicule
    {
        return $this->vehicule;
    }

    public function setVehicule(?Vehicule $vehicule): self
    {
        $this->vehicule = $vehicule;

        return $this;
    }

    public function calculateAmount()
    {
        $amount = ($this->getScale()->getRate()*$this->getKmTotal()) /*+ ($this->getScale()->getAmount()/12*)*/;
        $amount = round($amount, 2);
        $this->setAmount($amount);

        return $this;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(?string $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getScale(): ?Scale
    {
        return $this->scale;
    }

    public function setScale(?Scale $scale): self
    {
        $this->scale = $scale;

        return $this;
    }

    public function getTravelDate(): ?\DateTimeInterface
    {
        return $this->travel_date;
    }

    public function setTravelDate(?\DateTimeInterface $travel_date): self
    {
        $this->travel_date = $travel_date;

        return $this;
    }

    public function isIsReturn(): ?bool
    {
        return $this->is_return;
    }

    public function getFavories(){}

    public function setFavories($favories){
        $this->favories = $favories;
    }
    
    public function getPeriod(){}

    public function __toString()
    {
        $fmt = new \IntlDateFormatter(
            'fr_FR',
            \IntlDateFormatter::FULL,
            \IntlDateFormatter::FULL,
            'Europe/Paris',
            \IntlDateFormatter::GREGORIAN,
            'ccc'
        );

        $travelDay = ucfirst($fmt->format($this->travel_date));
    
        return sprintf("Trajet du %s %s de %s km",
            $travelDay,
            $this->travel_date->format("d/m/Y"),
            $this->km_total 
        );
    }

    public function resetId()
    {
        $this->id = null;
    }

    public function formatAddressWithName(?string $address): string
    {
        $address = (string) $address;

        $name = $this->getReport()->getUser()->resolveFavoriteAddressName($address);
        
        $addrEsc = htmlspecialchars($address, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($name) {
            $nameEsc = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return sprintf(
                '<div class="d-flex flex-column lh-sm"><span class="fw-semibold">%s</span><small class="text-muted">%s</small></div>',
                $nameEsc,
                $addrEsc
            );
        }

        return sprintf('<span>%s</span>', $addrEsc);
    }

    public function getLinesReportList(): string
    {
        return '';
    }

    public static function sanitizeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // 1. Décode les séquences \uXXXX (y compris paires de surrogates -> emoji)
        if (str_contains($value, '\\u')) {
            $value = preg_replace_callback(
                '/(?:\\\\u[0-9a-fA-F]{4})+/',
                fn (array $m): string => json_decode('"' . $m[0] . '"') ?? '',
                $value
            ) ?? $value;
        }

        // 2. Supprime tout ce qui n'est pas de l'UTF-8 valide (séquences cassées, surrogates isolés)
        $value = mb_scrub($value, 'UTF-8');

        // 3. Supprime les caractères hors plan multilingue de base : emoji et symboles
        //    (tout codepoint > U+FFFF), plus les caractères de contrôle
        $value = preg_replace(
            '/[\x{10000}-\x{10FFFF}]|[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
            '',
            $value
        ) ?? $value;

        // 4. Trim
        return trim($value);
    }
}
