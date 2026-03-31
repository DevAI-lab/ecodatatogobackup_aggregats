<?php

namespace App\Entity;

use App\Repository\ProduitAgricoleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProduitAgricoleRepository::class)]
class ProduitAgricole
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: false)]
    private ?string $nom = null;

    /**
     * @var Collection<int, SousIndicateur>
     */
    #[ORM\OneToMany(targetEntity: SousIndicateur::class, mappedBy: 'ProduitAgricole')]
    private Collection $sousIndicateurs;

    #[ORM\ManyToOne(inversedBy: 'produitAgricoles')]
    #[ORM\JoinColumn(nullable: false)]
    private ?TypeProduitAgricole $typeproduitagricole = null;

    public function __construct()
    {
        $this->sousIndicateurs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    /**
     * @return Collection<int, SousIndicateur>
     */
    public function getSousIndicateurs(): Collection
    {
        return $this->sousIndicateurs;
    }

    public function addSousIndicateur(SousIndicateur $sousIndicateur): static
    {
        if (!$this->sousIndicateurs->contains($sousIndicateur)) {
            $this->sousIndicateurs->add($sousIndicateur);
            $sousIndicateur->setProduitAgricole($this);
        }

        return $this;
    }

    public function removeSousIndicateur(SousIndicateur $sousIndicateur): static
    {
        if ($this->sousIndicateurs->removeElement($sousIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($sousIndicateur->getProduitAgricole() === $this) {
                $sousIndicateur->setProduitAgricole(null);
            }
        }

        return $this;
    }

    public function getTypeproduitagricole(): ?TypeProduitAgricole
    {
        return $this->typeproduitagricole;
    }

    public function setTypeproduitagricole(?TypeProduitAgricole $typeproduitagricole): static
    {
        $this->typeproduitagricole = $typeproduitagricole;

        return $this;
    }
}
