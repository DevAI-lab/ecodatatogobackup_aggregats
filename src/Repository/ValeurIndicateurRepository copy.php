<?php

namespace App\Repository;

use App\Entity\ValeurIndicateur;
use App\Entity\DomaineEconomique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ValeurIndicateur>
 */
class ValeurIndicateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ValeurIndicateur::class);
    }

    public function findByFiltres(
        $domaine, 
        $recherche = null, 
        $indicateurs = [], 
        $frequences = [], 
        $sousIndicateurs = [], 
        $dateDebut = null, // Recevra $dateDebutObj
        $dateFin = null    // Recevra $dateFinObj

    ) {
        $qb = $this->createQueryBuilder('v')
            ->join('v.indicateur', 'i')
            ->leftJoin('v.sousIndicateur', 'si') 
            ->join('v.periode', 'p')
            ->leftJoin('v.unite', 'u')
            ->addSelect('i', 'si', 'p', 'u') // Évite les requêtes N+1 (performance)
            ->where('i.domaineEconomique = :domaine')
            ->setParameter('domaine', $domaine);

        // 1. Recherche textuelle (Libellés)
        if ($recherche) {
            $qb->andWhere('si.libelle LIKE :search OR i.libelle LIKE :search OR p.libelle LIKE :search')
               ->setParameter('search', '%' . $recherche . '%');
        }

        // 2. Filtre par Indicateurs (IDs)
        if (!empty($indicateurs)) {
            $qb->andWhere('i.id IN (:inds)')
               ->setParameter('inds', $indicateurs);
        }

        // 3. Filtre par Sous-Indicateurs / Produits (IDs)
        if (!empty($sousIndicateurs)) {
            $qb->andWhere('si.id IN (:sousInds)')
               ->setParameter('sousInds', $sousIndicateurs);
        }

        // 4. Filtre par Fréquences (Ex: Mensuelle, Annuelle)
        if (!empty($frequences)) {
            $qb->andWhere('p.typePeriode IN (:freqs)')
               ->setParameter('freqs', $frequences);
        }

        // 5. Filtre par Plage de Dates (Basé sur les nouveaux champs de l'entité Période)
        if ($dateDebut) {
            $qb->andWhere('p.dateDebut >= :debut')
               ->setParameter('debut', $dateDebut);
        }
        
        if ($dateFin) {
            $qb->andWhere('p.dateFin <= :fin')
               ->setParameter('fin', $dateFin);
        }

        // Tri par date de début (plus logique pour une chronologie)
        return $qb->orderBy('p.dateDebut', 'ASC')
                  ->setMaxResults(1000) 
                  ->getQuery()
                  ->getArrayResult();
    }

    public function findBySousIndicateurs(array $sousIndicateurs): array
    {
    return $this->createQueryBuilder('v')
        ->join('v.periode', 'p')
        ->addSelect('p')
        ->join('v.unite', 'u')
        ->addSelect('u')
        ->andWhere('v.sousIndicateur IN (:sous)')
        ->setParameter('sous', $sousIndicateurs)
        ->orderBy('p.annee', 'DESC')
        ->getQuery()
        ->getResult();
    }

  
    public function findByDomaine(
    DomaineEconomique $domaine,
    int $offset = 0
): array {
    return $this->createQueryBuilder('v')
        // On lie la valeur directement à l'indicateur (chemin le plus court)
        ->join('v.indicateur', 'i') 
        ->join('i.domaineEconomique', 'd')
        // On récupère les autres infos pour l'affichage
        ->join('v.sousIndicateur', 's')
        ->join('v.periode', 'p')
        ->join('v.unite', 'u')
        // On sélectionne tout pour éviter des requêtes SQL supplémentaires en Twig
        ->addSelect('i', 's', 'p', 'u')
        // Filtrage
        ->where('d = :domaine')
        ->setParameter('domaine', $domaine)
        // Organisation
        ->setFirstResult($offset)
        ->orderBy('p.annee', 'DESC')
        ->addOrderBy('p.trimestre', 'DESC')
        ->setMaxResults(100)
        ->getQuery()
        ->getResult();
}


}
