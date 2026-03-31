<?php

namespace App\Entity;

use App\Repository\IndicateurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: IndicateurRepository::class)]
#[ORM\Table(
    name: 'indicateur',
    uniqueConstraints: [
        new ORM\UniqueConstraint(name: 'uq_indicateur_code', columns: ['code'])
    ]
)]

class Indicateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $code = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $libelle = null;

     #[ORM\Column(type: Types::TEXT , length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?string $type_graphique_override = null;

     #[ORM\Column(nullable: true)]
    private ?string $uniteAxeY = null;

    #[ORM\Column(nullable:true)]
    private ?bool $actif = null;

    #[ORM\Column(nullable: true)]
    private ?int $ordreAffichage = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateCreation = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateMiseAJour = null;

    #[ORM\ManyToOne(inversedBy: 'indicateur')]
    #[ORM\JoinColumn(nullable: false)]
    private ?DomaineEconomique $domaineEconomique = null;

    /**
     * @var Collection<int, SousIndicateur>
     */
    #[ORM\OneToMany(targetEntity: SousIndicateur::class, mappedBy: 'indicateur')]
    private Collection $SousIndicateur;

    public function __construct()
    {
        $this->SousIndicateur = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }


     public function getType_graphique_override(): ?string
    {
        return $this->type_graphique_override;
    }

    public function setType_graphique_override(string $type_graphique_override): static
    {
        $this->type_graphique_override = $type_graphique_override;

        return $this;
    }

     public function getUniteAxeY(): ?string
    {
        return $this->uniteAxeY;
    }

    public function setUniteAxeY(string $uniteAxeY): static
    {
        $this->uniteAxeY = $uniteAxeY;

        return $this;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->$description;

        return $this;
    }

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getOrdreAffichage(): ?int
    {
        return $this->ordreAffichage;
    }

    public function setOrdreAffichage(?int $ordreAffichage): static
    {
        $this->ordreAffichage = $ordreAffichage;

        return $this;
    }

    public function getDateCreation(): ?\DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function setDateCreation(?\DateTimeImmutable $dateCreation): static
    {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    public function getDateMiseAJour(): ?\DateTimeImmutable
    {
        return $this->dateMiseAJour;
    }

    public function setDateMiseAJour(?\DateTimeImmutable $dateMiseAJour): static
    {
        $this->dateMiseAJour = $dateMiseAJour;

        return $this;
    }

    public function getDomaineEconomique(): ?DomaineEconomique
    {
        return $this->domaineEconomique;
    }

    public function setDomaineEconomique(?DomaineEconomique $domaineEconomique): static
    {
        $this->domaineEconomique = $domaineEconomique;

        return $this;
    }

    /**
     * @return Collection<int, SousIndicateur>
     */
    public function getSousIndicateur(): Collection
    {
        return $this->SousIndicateur;
    }

    public function addSousIndicateur(SousIndicateur $sousIndicateur): static
    {
        if (!$this->SousIndicateur->contains($sousIndicateur)) {
            $this->SousIndicateur->add($sousIndicateur);
            $sousIndicateur->setIndicateur($this);
        }

        return $this;
    }

    public function removeSousIndicateur(SousIndicateur $sousIndicateur): static
    {
        if ($this->SousIndicateur->removeElement($sousIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($sousIndicateur->getIndicateur() === $this) {
                $sousIndicateur->setIndicateur(null);
            }
        }

        return $this;
    }
}
