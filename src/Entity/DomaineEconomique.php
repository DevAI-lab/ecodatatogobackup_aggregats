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
    private ?string $typeGraphique = null;

    #[ORM\Column(length: 25, nullable:true)]
    private ?string $couleurGraphique= null;

    
    /**
     * @var Collection<int, Indicateur>
     */
    #[ORM\OneToMany(targetEntity: Indicateur::class, mappedBy: 'domaineEconomique')]
    private Collection $indicateur;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'domaines')]
    private Collection $users;

    /**
     * @var Collection<int, ImportLog>
     */
    #[ORM\OneToMany(targetEntity: ImportLog::class, mappedBy: 'domaine')]
    private Collection $importLogs;

    public function __construct()
    {
        $this->indicateur = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->importLogs = new ArrayCollection();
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

     public function getTypeGraphique(): ?string
    {
        return $this->typeGraphique;
    }

    public function setTypeGraphique(string $typeGraphique): static
    {
        $this->libelle = $typeGraphique;

        return $this;
    }

      public function getCouleurGraphique(): ?string
    {
        return $this->couleurGraphique;
    }

    public function setCouleurGraphique(string $couleurGraphique): static
    {
        $this->libelle = $couleurGraphique;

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

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): static
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
            $user->addDomaine($this);
        }

        return $this;
    }

    public function removeUser(User $user): static
    {
        if ($this->users->removeElement($user)) {
            $user->removeDomaine($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, ImportLog>
     */
    public function getImportLogs(): Collection
    {
        return $this->importLogs;
    }

    public function addImportLog(ImportLog $importLog): static
    {
        if (!$this->importLogs->contains($importLog)) {
            $this->importLogs->add($importLog);
            $importLog->setDomaine($this);
        }

        return $this;
    }

    public function removeImportLog(ImportLog $importLog): static
    {
        if ($this->importLogs->removeElement($importLog)) {
            // set the owning side to null (unless already changed)
            if ($importLog->getDomaine() === $this) {
                $importLog->setDomaine(null);
            }
        }

        return $this;
    }
}
