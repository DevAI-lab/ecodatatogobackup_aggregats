<?php

namespace App\Entity;

use App\Repository\UniteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UniteRepository::class)]
#[ORM\Table(
    name: 'unite',
    uniqueConstraints: [
        new ORM\UniqueConstraint(name: 'uq_unite', columns: ['libelle', 'symbole'])
    ]
)]
class Unite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: false)]
    private ?string $libelle = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $symbole = null;

    /**
     * @var Collection<int, ValeurIndicateur>
     */
    #[ORM\OneToMany(targetEntity: ValeurIndicateur::class, mappedBy: 'unite')]
    private Collection $valeurIndicateurs;

    public function __construct()
    {
        $this->valeurIndicateurs = new ArrayCollection();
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

    public function getSymbole(): ?string
    {
        return $this->symbole;
    }

    public function setSymbole(string $symbole): static
    {
        $this->symbole = $symbole;

        return $this;
    }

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
            $valeurIndicateur->setUnite($this);
        }

        return $this;
    }

    public function removeValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if ($this->valeurIndicateurs->removeElement($valeurIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($valeurIndicateur->getUnite() === $this) {
                $valeurIndicateur->setUnite(null);
            }
        }

        return $this;
    }
}
