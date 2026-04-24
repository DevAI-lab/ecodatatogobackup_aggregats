<?php

namespace App\Entity;

use App\Repository\AnnonceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AnnonceRepository::class)]
class Annonce
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $Titre = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $Contenu = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $Image = null;

    #[ORM\Column]
    private ?\DateTime $DatePublication = null;

    #[ORM\Column(nullable: true)]
    private ?bool $EstPrioritaire = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->Titre;
    }

    public function setTitre(?string $Titre): static
    {
        $this->Titre = $Titre;

        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->Contenu;
    }

    public function setContenu(?string $Contenu): static
    {
        $this->Contenu = $Contenu;

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->Image;
    }

    public function setImage(?string $Image): static
    {
        $this->Image = $Image;

        return $this;
    }

    public function getDatePublication(): ?\DateTime
    {
        return $this->DatePublication;
    }

    public function setDatePublication(\DateTime $DatePublication): static
    {
        $this->DatePublication = $DatePublication;

        return $this;
    }

    public function isEstPrioritaire(): ?bool
    {
        return $this->EstPrioritaire;
    }

    public function setEstPrioritaire(?bool $EstPrioritaire): static
    {
        $this->EstPrioritaire = $EstPrioritaire;

        return $this;
    }
}
