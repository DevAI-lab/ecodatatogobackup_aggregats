<?php

namespace App\Entity;

use App\Repository\TypeProduitAgricoleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TypeProduitAgricoleRepository::class)]
class TypeProduitAgricole
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: false)]
    private ?string $libelle = null;

    /**
     * @var Collection<int, ProduitAgricole>
     */
    #[ORM\OneToMany(targetEntity: ProduitAgricole::class, mappedBy: 'typeproduitagricole')]
    private Collection $produitAgricoles;

    public function __construct()
    {
        $this->produitAgricoles = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    /**
     * @return Collection<int, ProduitAgricole>
     */
    public function getProduitAgricoles(): Collection
    {
        return $this->produitAgricoles;
    }

    public function addProduitAgricole(ProduitAgricole $produitAgricole): static
    {
        if (!$this->produitAgricoles->contains($produitAgricole)) {
            $this->produitAgricoles->add($produitAgricole);
            $produitAgricole->setTypeproduitagricole($this);
        }

        return $this;
    }

    public function removeProduitAgricole(ProduitAgricole $produitAgricole): static
    {
        if ($this->produitAgricoles->removeElement($produitAgricole)) {
            // set the owning side to null (unless already changed)
            if ($produitAgricole->getTypeproduitagricole() === $this) {
                $produitAgricole->setTypeproduitagricole(null);
            }
        }

        return $this;
    }
}
