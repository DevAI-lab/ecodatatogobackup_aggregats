<?php

namespace App\Entity;

use App\Repository\ImportLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ImportLogRepository::class)]
class ImportLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateOperation = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $nomFichier = null;

    #[ORM\Column(length: 50)]
    private ?string $type = null; // 'Succès', 'Partiel' ou 'Erreur'

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $auteur = null;

    #[ORM\ManyToOne(inversedBy: 'importLogs')]
    private ?DomaineEconomique $domaine = null;

    // --- GETTERS & SETTERS ---

    public function getId(): ?int { return $this->id; }
    public function getDateOperation(): ?\DateTimeImmutable { return $this->dateOperation; }
    public function setDateOperation(\DateTimeImmutable $dateOperation): static { $this->dateOperation = $dateOperation; return $this; }
    public function getNomFichier(): ?string { return $this->nomFichier; }
    public function setNomFichier(?string $nomFichier): static { $this->nomFichier = $nomFichier; return $this; }
    public function getType(): ?string { return $this->type; }
    public function setType(string $type): static { $this->type = $type; return $this; }
    public function getMessage(): ?string { return $this->message; }
    public function setMessage(?string $message): static { $this->message = $message; return $this; }
    public function getAuteur(): ?User { return $this->auteur; }
    public function setAuteur(?User $auteur): static { $this->auteur = $auteur; return $this; }
    public function getDomaine(): ?DomaineEconomique { return $this->domaine; }
    public function setDomaine(?DomaineEconomique $domaine): static { $this->domaine = $domaine; return $this; }


    public function __construct()
    {
        // Initialise la date automatiquement à "maintenant"
        $this->dateOperation = new \DateTimeImmutable();
    }
}
