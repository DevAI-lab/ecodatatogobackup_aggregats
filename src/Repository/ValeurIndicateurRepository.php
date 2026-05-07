<?php

namespace App\Repository;

use App\Entity\ValeurIndicateur;
use App\Entity\DomaineEconomique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\QueryBuilder; // Très important pour le typage de appliquerFiltresCommuns

/**
 * @extends ServiceEntityRepository<ValeurIndicateur>
 */
class ValeurIndicateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ValeurIndicateur::class);
    }

    /**
     * MÉTHODE CENTRALE : Contient toute la logique de filtrage.
     * Utilisée à la fois pour récupérer les données ET pour les compter.
     */
    private function appliquerFiltresCommuns(
        QueryBuilder $qb, 
        $domaine, 
        $recherche, 
        $indicateurs, 
        $frequences, 
        $sousIndicateurs, 
        $dateDebut, 
        $dateFin
    ): QueryBuilder {
        // Jointures strictement nécessaires pour les filtres
        $qb->join('v.indicateur', 'i')
           ->leftJoin('v.sousIndicateur', 'si') 
           ->join('v.periode', 'p')
           ->where('i.domaineEconomique = :domaine')
           ->setParameter('domaine', $domaine);

        if ($recherche) {
            $qb->andWhere('si.libelle LIKE :search OR i.libelle LIKE :search OR p.libelle LIKE :search')
               ->setParameter('search', '%' . $recherche . '%');
        }

        if (!empty($indicateurs)) {
            $qb->andWhere('i.id IN (:inds)')->setParameter('inds', $indicateurs);
        }

        if (!empty($sousIndicateurs)) {
            $qb->andWhere('si.id IN (:sousInds)')->setParameter('sousInds', $sousIndicateurs);
        }

        if (!empty($frequences)) {
        // Si c'est une chaîne simple (une seule fréquence), on la traite correctement
            $qb->andWhere('p.typePeriode = :freqs')->setParameter('freqs', $frequences);        
       }

        if ($dateDebut) {
            $qb->andWhere('p.dateDebut >= :debut')->setParameter('debut', $dateDebut);
        }
        
        if ($dateFin) {
            $qb->andWhere('p.dateFin <= :fin')->setParameter('fin', $dateFin);
        }

        return $qb;
    }

    /**
     * MÉTHODE DE RECHERCHE PAGINÉE (Pour le tableau et les graphiques)
     */
    public function findByFiltres(
        $domaine, 
        $recherche = null, 
        $indicateurs = [], 
        $frequences = [], 
        $sousIndicateurs = [], 
        $dateDebut = null, 
        $dateFin = null,
        int $page = 1,    
        int $limit = 200   
    ): array {
        $offset = ($page - 1) * $limit; // Calcul du point de départ

        $qb = $this->createQueryBuilder('v');
        
        // 1. On sélectionne les champs (optimisation RAM)
        $qb->select('v.valeur', 'v.id', 'v.valide')
           ->addSelect('i.libelle as ind_libelle', 'i.id as ind_id')
           ->addSelect('si.libelle as sous_ind_libelle', 'si.id as sous_ind_id')
           ->addSelect('p.libelle as periode_libelle', 'p.annee', 'p.id as periode_id')
           ->addSelect('u.libelle as unite_libelle')
           ->leftJoin('v.unite', 'u'); // On ajoute l'unité ici car elle n'est pas dans les filtres communs

        // 2. On applique tous les filtres dynamiques
        $this->appliquerFiltresCommuns($qb, $domaine, $recherche, $indicateurs, $frequences, $sousIndicateurs, $dateDebut, $dateFin);

        // 3. On applique le tri et la pagination, puis on retourne le résultat
        return $qb->orderBy('p.dateDebut', 'ASC')
                  ->setFirstResult($offset)
                  ->setMaxResults($limit) // Utilise bien la variable $limit passée en paramètre
                  ->getQuery()
                  ->getArrayResult();
    }

    /**
     * MÉTHODE DE COMPTAGE (Pour savoir combien de pages existent au total)
     */
    public function countByFiltres(
        $domaine, 
        $recherche = null, 
        $indicateurs = [], 
        $frequences = [], 
        $sousIndicateurs = [], 
        $dateDebut = null, 
        $dateFin = null
    ): int {
        $qb = $this->createQueryBuilder('v')
                   ->select('COUNT(v.id)');

        // On applique EXACTEMENT les mêmes filtres que la recherche
        $this->appliquerFiltresCommuns($qb, $domaine, $recherche, $indicateurs, $frequences, $sousIndicateurs, $dateDebut, $dateFin);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * MÉTHODES EXISTANTES CONSERVÉES
     */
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
            ->join('v.indicateur', 'i') 
            ->join('i.domaineEconomique', 'd')
            ->join('v.sousIndicateur', 's')
            ->join('v.periode', 'p')
            ->join('v.unite', 'u')
            ->addSelect('i', 's', 'p', 'u')
            ->where('d = :domaine')
            ->setParameter('domaine', $domaine)
            ->setFirstResult($offset)
            ->orderBy('p.annee', 'DESC')
            ->addOrderBy('p.trimestre', 'DESC')
            ->setMaxResults(50)
            ->getQuery()
            ->getResult();
    }
}