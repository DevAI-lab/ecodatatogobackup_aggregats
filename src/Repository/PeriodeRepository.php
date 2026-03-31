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
    public function findUsedByIndicateurAndFrequence(int $indicateurId, string $frequence)
    {
        $qb = $this->createQueryBuilder('p')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.periode = p')
            ->where('v.indicateur = :indId')
            ->andWhere('p.typePeriode = :freq')
            ->setParameter('indId', $indicateurId)
            ->setParameter('freq', $frequence);

        if ($frequence !== 'toutes') {
            $qb->andWhere('p.typePeriode = :freq')
               ->setParameter('freq', $frequence);
        }
        
        return $qb->orderBy('p.date_reference', 'ASC')
            ->getQuery()
            ->getResult();
    }


    public function findPeriodesByAnneeRange(int $indicateurId, string $frequence, int $anneeDebut, int $anneeFin)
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
}

}