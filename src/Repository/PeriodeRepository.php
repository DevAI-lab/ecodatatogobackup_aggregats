<?php

namespace App\Repository;

use App\Entity\Periode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Periode>
 */
class PeriodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Periode::class);
    }

    /**
     * MÉTHODE 1 : Récupérer les années distinctes pour un indicateur
     * Basée sur votre logique d'optimisation
     */
    public function findAnneesByIndicateur(int $indicateurId, string $frequence): array
    {
        $results = $this->createQueryBuilder('p')
            ->select('DISTINCT p.annee')
            ->innerJoin('p.valeurIndicateurs', 'v')
            ->where('v.indicateur = :ind')
            ->andWhere('p.typePeriode = :freq')
            ->setParameter('ind', $indicateurId)
            ->setParameter('freq', $frequence)
            ->orderBy('p.annee', 'DESC')
            ->getQuery()
            ->getScalarResult();

        // On extrait les valeurs pour avoir un tableau simple d'années [2024, 2023, ...]
        return array_column($results, 'annee');
    }

    /**
     * MÉTHODE 2 : Récupérer les périodes d'une année précise
     * Basée sur votre logique d'optimisation
     */
    public function findPeriodesByAnnee(int $indicateurId, string $frequence, int $annee): array
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.valeurIndicateurs', 'v')
            ->where('v.indicateur = :ind')
            ->andWhere('p.typePeriode = :freq')
            ->andWhere('p.annee = :annee')
            ->setParameter('ind', $indicateurId)
            ->setParameter('freq', $frequence)
            ->setParameter('annee', $annee)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * MÉTHODE EXISTANTE : Conservée pour la compatibilité de la plateforme
     */
  /**
     * MÉTHODE MISE À JOUR : Gère les plages d'années optionnelles et le tri croissant
     */
    /**public function findUsedByIndicateurAndFrequence(
        int $indicateurId, 
        string $frequence, 
        ?int $anneeDebut = null, 
        ?int $anneeFin = null
    ) {
        $qb = $this->createQueryBuilder('p')
            ->select('p.id', 'p.libelle', 'p.annee', 'p.dateDebut') // Remplacé date_reference par dateDebut
            ->innerJoin('p.valeurIndicateurs', 'v')
            ->where('v.indicateur = :indId')
            ->andWhere('p.typePeriode = :freq')
            ->setParameter('indId', $indicateurId)
            ->setParameter('freq', $frequence);

        // Si le JS envoie une année de début, on filtre
        if ($anneeDebut) {
            $qb->andWhere('p.annee >= :debut')
               ->setParameter('debut', $anneeDebut);
        }

        // Si le JS envoie une année de fin, on filtre
        if ($anneeFin) {
            $qb->andWhere('p.annee <= :fin')
               ->setParameter('fin', $anneeFin);
        }

        return $qb->orderBy('p.dateDebut', 'ASC') // Tri croissant par dateDebut
            ->addOrderBy('p.annee', 'ASC') 
            ->distinct()
            ->getQuery()
            ->getArrayResult();
    }*/

    // src/Repository/PeriodeRepository.php

        public function findUsedByIndicateurAndFrequence(
            int $indicateurId, 
            ?string $frequence = null, // AJOUT DU ? pour accepter null
            ?int $anneeDebut = null, 
            ?int $anneeFin = null
        ) {
            $qb = $this->createQueryBuilder('p')
                ->select('p.id', 'p.libelle', 'p.annee', 'p.dateDebut')
                ->innerJoin('p.valeurIndicateurs', 'v')
                ->where('v.indicateur = :indId')
                ->setParameter('indId', $indicateurId);

            // MODIFICATION : On n'applique le filtre de fréquence que s'il est fourni
            if ($frequence !== null) {
                $qb->andWhere('p.typePeriode = :freq')
                ->setParameter('freq', $frequence);
            }

            if ($anneeDebut) {
                $qb->andWhere('p.annee >= :debut')
                ->setParameter('debut', $anneeDebut);
            }

            if ($anneeFin) {
                $qb->andWhere('p.annee <= :fin')
                ->setParameter('fin', $anneeFin);
            }

            // On utilise DISTINCT pour ne pas avoir 12 fois la même année 
            // si on récupère des données mensuelles pour peupler un filtre annuel
            return $qb->orderBy('p.dateDebut', 'ASC')
                ->addOrderBy('p.annee', 'ASC') 
                ->distinct()
                ->getQuery()
                ->getArrayResult();
        }


        /**public function findPeriodesByAnneeRange(int $indicateurId, string $frequence, int $anneeDebut, int $anneeFin)
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.periode = p')
            ->where('v.indicateur = :indId')
            ->andWhere('p.typePeriode = :freq')
            // On filtre par l'année extraite de la date de référence
            ->andWhere('YEAR(p.date_reference) >= :debut')
            ->andWhere('YEAR(p.date_reference) <= :fin')
            ->setParameter('indId', $indicateurId)
            ->setParameter('freq', $frequence)
            ->setParameter('debut', $anneeDebut)
            ->setParameter('fin', $anneeFin)
            ->orderBy('p.date_reference', 'ASC')
            ->distinct()
            ->getQuery()
            ->getResult();
    }*/

    public function findPeriodesByAnneeRange(int $indicateurId, string $frequence, int $anneeDebut, int $anneeFin)
    {
        return $this->createQueryBuilder('p')
            //->innerJoin('v.periode', 'p') // Correction jointure
            ->innerJoin('p.valeurIndicateurs', 'v') 
            ->where('v.indicateur = :indId')
            ->andWhere('p.typePeriode = :freq')
            ->andWhere('YEAR(p.dateDebut) >= :debut') // dateDebut au lieu de date_reference
            ->andWhere('YEAR(p.dateDebut) <= :fin')   // dateDebut au lieu de date_reference
            ->setParameter('indId', $indicateurId)
            ->setParameter('freq', $frequence)
            ->setParameter('debut', $anneeDebut)
            ->setParameter('fin', $anneeFin)
            ->orderBy('p.dateDebut', 'ASC') // dateDebut au lieu de date_reference
            ->distinct()
            ->getQuery()
            ->getResult();
    }


}