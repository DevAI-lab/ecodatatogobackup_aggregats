<?php

namespace App\Entity;

use App\Repository\ValeurIndicateurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ValeurIndicateurRepository::class)]
#[ORM\Table(
    name: 'valeur_indicateur',
    uniqueConstraints: [
        new ORM\UniqueConstraint(
            name: 'uq_valeur_unique',
            columns: ['sous_indicateur_id', 'periode_id']
        )
    ]
)]
class ValeurIndicateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 20, scale: 5, nullable: true)]
    private ?string $valeur = null;

    #[ORM\Column(nullable: true)]
    private ?bool $valide = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $datePublication = null;

    #[ORM\ManyToOne(inversedBy: 'ValeurIndicateur')]
    #[ORM\JoinColumn(nullable: false)]
    private ?SousIndicateur $sousIndicateur = null;

    #[ORM\ManyToOne(targetEntity: Indicateur::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Indicateur $indicateur = null;

    #[ORM\ManyToOne(inversedBy: 'valeurIndicateurs')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Periode $periode = null;

    #[ORM\ManyToOne(inversedBy: 'valeurIndicateurs')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Unite $unite = null;

    #[ORM\ManyToOne(inversedBy: 'valeurIndicateurs')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Source $source = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getValeur(): ?string
    {
        return $this->valeur;
    }

    public function setValeur(?string $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }

    public function isValide(): ?bool
    {
        return $this->valide;
    }

    public function setValide(bool $valide): static
    {
        $this->valide = $valide;

        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function getDatePublication(): ?\DateTime
    {
        return $this->datePublication;
    }

    public function setDatePublication(?\DateTime $datePublication): static
    {
        $this->datePublication = $datePublication;

        return $this;
    }

    public function getIndicateur(): ?Indicateur
    {
        return $this->indicateur;
    }

    public function setIndicateur(?Indicateur $indicateur): self
    {
        $this->indicateur = $indicateur;
        return $this;
    }
    
    public function getSousIndicateur(): ?SousIndicateur
    {
        return $this->sousIndicateur;
    }

    public function setSousIndicateur(?SousIndicateur $sousIndicateur): static
    {
        $this->sousIndicateur = $sousIndicateur;

        return $this;
    }

    public function getPeriode(): ?Periode
    {
        return $this->periode;
    }

    public function setPeriode(?Periode $periode): static
    {
        $this->periode = $periode;

        return $this;
    }

    public function getUnite(): ?Unite
    {
        return $this->unite;
    }

    public function setUnite(?Unite $unite): static
    {
        $this->unite = $unite;

        return $this;
    }

    public function getSource(): ?Source
    {
        return $this->source;
    }

    public function setSource(?Source $source): static
    {
        $this->source = $source;

        return $this;
    }
}
