<?php

namespace App\Entity;

use App\Repository\SousIndicateurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SousIndicateurRepository::class)]
class SousIndicateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $code = null;

    #[ORM\Column(length: 255, nullable: false)]
    private ?string $libelle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $groupe = null;

    #[ORM\Column(nullable: true)]
    private ?bool $actif = null;

    #[ORM\Column(nullable: true)]
    private ?int $ordreAffichage = null;

    #[ORM\ManyToOne(inversedBy: 'SousIndicateur')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Indicateur $indicateur = null;

    /**
     * @var Collection<int, ValeurIndicateur>
     */
    #[ORM\OneToMany(targetEntity: ValeurIndicateur::class, mappedBy: 'sousIndicateur')]
    private Collection $ValeurIndicateur;

    #[ORM\ManyToOne(inversedBy: 'sousIndicateurs')]
    #[ORM\JoinColumn(nullable: true)]
    private ?ProduitAgricole $ProduitAgricole = null;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'sousIndicateursEnfants')]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true)]
    private ?self $parent = null;

    #[ORM\OneToMany(mappedBy: 'parent', targetEntity: self::class)]
    private Collection $sousIndicateursEnfants;
    
    public function __construct()
    {
        $this->ValeurIndicateur = new ArrayCollection();
        $this->sousIndicateursEnfants = new ArrayCollection();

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

    public function getGroupe(): ?string
    {
        return $this->groupe;
    }

    public function setGroupe(?string $groupe): static
    {
        $this->groupe = $groupe;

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

    public function getIndicateur(): ?Indicateur
    {
        return $this->indicateur;
    }

    public function setIndicateur(?Indicateur $indicateur): static
    {
        $this->indicateur = $indicateur;

        return $this;
    }

     // Getters et Setters obligatoires
    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): self
    {
        $this->parent = $parent;
        return $this;
    }

    public function getSousIndicateursEnfants(): Collection
    {
        return $this->sousIndicateursEnfants;
    }


    /**
     * @return Collection<int, ValeurIndicateur>
     */
    public function getValeurIndicateur(): Collection
    {
        return $this->ValeurIndicateur;
    }

    public function addValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if (!$this->ValeurIndicateur->contains($valeurIndicateur)) {
            $this->ValeurIndicateur->add($valeurIndicateur);
            $valeurIndicateur->setSousIndicateur($this);
        }

        return $this;
    }

    public function removeValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if ($this->ValeurIndicateur->removeElement($valeurIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($valeurIndicateur->getSousIndicateur() === $this) {
                $valeurIndicateur->setSousIndicateur(null);
            }
        }

        return $this;
    }

    public function getProduitAgricole(): ?ProduitAgricole
    {
        return $this->ProduitAgricole;
    }

    public function setProduitAgricole(?ProduitAgricole $ProduitAgricole): static
    {
        $this->ProduitAgricole = $ProduitAgricole;

        return $this;
    }
}
