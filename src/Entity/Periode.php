<?php

namespace App\Entity;

use App\Repository\PeriodeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PeriodeRepository::class)]
#[ORM\Table(
    name: 'periode',
    uniqueConstraints: [
        new ORM\UniqueConstraint(
            name: 'uq_periode_unique',
            columns: ['type_periode', 'annee', 'trimestre', 'mois']
        )
    ]
)]
class Periode
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, nullable: false)]
    private ?string $typePeriode = null;

    #[ORM\Column(nullable: true)]
    private ?int $annee = null;

    #[ORM\Column(nullable: true)]
    private ?int $trimestre = null;

    #[ORM\Column(nullable: true)]
    private ?int $mois = null;

    #[ORM\Column(nullable: true)]
    private ?string $libelle = null;


    /*#[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateDebut = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateFin = null;*/

    /**
     * @var Collection<int, ValeurIndicateur>
     */
    #[ORM\OneToMany(targetEntity: ValeurIndicateur::class, mappedBy: 'periode')]
    private Collection $valeurIndicateurs;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateDebut = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateFin = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $date_reference = null;

    public function __construct()
    {
        $this->valeurIndicateurs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTypePeriode(): ?string
    {
        return $this->typePeriode;
    }

    public function setTypePeriode(string $typePeriode): static
    {
        $this->typePeriode = $typePeriode;

        return $this;
    }

    public function getAnnee(): ?int
    {
        return $this->annee;
    }

    public function setAnnee(int $annee): static
    {
        $this->annee = $annee;

        return $this;
    }

    public function getTrimestre(): ?int
    {
        return $this->trimestre;
    }

    public function setTrimestre(?int $trimestre): static
    {
        $this->trimestre = $trimestre;

        return $this;
    }

    public function getMois(): ?int
    {
        return $this->mois;
    }

    public function setMois(?int $mois): static
    {
        $this->mois = $mois;

        return $this;
    }

     public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }
/*
    public function getDateDebut(): ?\DateTime
    {
        return $this->dateDebut;
    }

    public function setDateDebut(?\DateTime $dateDebut): static
    {
        $this->dateDebut = $dateDebut;

        return $this;
    }

    public function getDateFin(): ?\DateTime
    {
        return $this->dateFin;
    }

    public function setDateFin(?\DateTime $dateFin): static
    {
        $this->dateFin = $dateFin;

        return $this;
    }*/

    /**
     * @return Collection<int, ValeurIndicateur>
     */
    public function getValeurIndicateurs(): Collection
    {
        return $this->valeurIndicateurs;
    }

    public function addValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if (!$this->valeurIndicateurs->contains($valeurIndicateur)) {
            $this->valeurIndicateurs->add($valeurIndicateur);
            $valeurIndicateur->setPeriode($this);
        }

        return $this;
    }

    public function removeValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if ($this->valeurIndicateurs->removeElement($valeurIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($valeurIndicateur->getPeriode() === $this) {
                $valeurIndicateur->setPeriode(null);
            }
        }

        return $this;
    }

    public function getDateDebut(): ?\DateTime
    {
        return $this->dateDebut;
    }

    public function setDateDebut(?\DateTime $dateDebut): static
    {
        $this->dateDebut = $dateDebut;

        return $this;
    }

    public function getDateFin(): ?\DateTime
    {
        return $this->dateFin;
    }

    public function setDateFin(?\DateTime $dateFin): static
    {
        $this->dateFin = $dateFin;

        return $this;
    }

    public function getDateReference(): ?\DateTime
    {
        return $this->date_reference;
    }

    public function setDateReference(?\DateTime $date_reference): static
    {
        $this->date_reference = $date_reference;

        return $this;
    }
}
