<?php

namespace App\Entity;

use App\Repository\SourceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SourceRepository::class)]
class Source
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: false)]
    private ?string $nom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lien = null;

    /**
     * @var Collection<int, ValeurIndicateur>
     */
    #[ORM\OneToMany(targetEntity: ValeurIndicateur::class, mappedBy: 'source')]
    private Collection $valeurIndicateurs;

    public function __construct()
    {
        $this->valeurIndicateurs = new ArrayCollection();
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getLien(): ?string
    {
        return $this->lien;
    }

    public function setLien(?string $lien): static
    {
        $this->lien = $lien;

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
            $valeurIndicateur->setSource($this);
        }

        return $this;
    }

    public function removeValeurIndicateur(ValeurIndicateur $valeurIndicateur): static
    {
        if ($this->valeurIndicateurs->removeElement($valeurIndicateur)) {
            // set the owning side to null (unless already changed)
            if ($valeurIndicateur->getSource() === $this) {
                $valeurIndicateur->setSource(null);
            }
        }

        return $this;
    }
}
