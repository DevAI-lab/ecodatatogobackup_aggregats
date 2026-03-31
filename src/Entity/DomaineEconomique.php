<?php

namespace App\Entity;

use App\Repository\DomaineEconomiqueRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DomaineEconomiqueRepository::class)]
class DomaineEconomique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $code = null;

    #[ORM\Column(length: 255)]
    private ?string $libelle = null;

    #[ORM\Column(length: 255, nullable:true)]
    private ?string $description = null;

    #[ORM\Column(nullable:true)]
    private ?bool $actif = null;

    #[ORM\Column(nullable: true)]
    private ?int $ordreAffichage = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateCreation = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateMiseAJour = null;

    #[ORM\Column(length: 55, nullable:true)]
    private ?string $type_graphique = null;

    #[ORM\Column(length: 25, nullable:true)]
    private ?string $couleur_graphique= null;

    
    /**
     * @var Collection<int, Indicateur>
     */
    #[ORM\OneToMany(targetEntity: Indicateur::class, mappedBy: 'domaineEconomique')]
    private Collection $indicateur;

    public function __construct()
    {
        $this->indicateur = new ArrayCollection();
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
        $this->description = $description;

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

    /**
     * @return Collection<int, Indicateur>
     */
    public function getIndicateur(): Collection
    {
        return $this->indicateur;
    }

     public function getType_graphique(): ?string
    {
        return $this->type_graphique;
    }

    public function setType_graphique(string $type_graphique): static
    {
        $this->libelle = $type_graphique;

        return $this;
    }

      public function getCouleur_graphique(): ?string
    {
        return $this->couleur_graphique;
    }

    public function setCouleur_graphique(string $couleur_graphique): static
    {
        $this->libelle = $couleur_graphique;

        return $this;
    }


    public function addIndicateur(Indicateur $indicateur): static
    {
        if (!$this->indicateur->contains($indicateur)) {
            $this->indicateur->add($indicateur);
            $indicateur->setDomaineEconomique($this);
        }

        return $this;
    }

    public function removeIndicateur(Indicateur $indicateur): static
    {
        if ($this->indicateur->removeElement($indicateur)) {
            // set the owning side to null (unless already changed)
            if ($indicateur->getDomaineEconomique() === $this) {
                $indicateur->setDomaineEconomique(null);
            }
        }

        return $this;
    }
}
