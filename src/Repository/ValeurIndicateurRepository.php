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

    // ValeurIndicateurRepository.php
    // une fonction qui calcule les autres périodes à base de celles qui sont déjç disponibles dans le base de données
        /*public function findAggregatedData(
            $domaine, 
            $indicateurs, 
            $frequenceCible, 
            $anneeDebut, 
            $anneeFin, 
            $sousIndicateurs = [], // Ajout du paramètre à la 6ème place
            $typeCalcul = 'SUM'
            )
        {
            $qb = $this->createQueryBuilder('v');

            // Définition de la "Période Virtuelle" selon la cible choisie par l'user
            $formuleLabel = match ($frequenceCible) {
                'Annuelle' => "YEAR(p.dateDebut)",
                'Semestrielle' => "CONCAT(YEAR(p.dateDebut), ' - Semestre ', IF(MONTH(p.dateDebut) <= 6, '1', '2'))",
                'Trimestrielle' => "CONCAT(YEAR(p.dateDebut), ' - Trimestre ', QUARTER(p.dateDebut))",
                default => "p.libelle"
            };

            $qb->select('i.libelle AS ind_libelle', 'si.libelle AS sous_ind_libelle')
            ->addSelect("$formuleLabel AS periode_libelle")
            ->addSelect("$typeCalcul(v.valeur) AS valeur") // SUM ou AVG
            ->addSelect('COUNT(v.id) AS nb_present') // Pour savoir s'il en manque
            ->addSelect('GROUP_CONCAT(p.libelle SEPARATOR ", ") AS liste_periodes')
            ->join('v.indicateur', 'i')
            ->leftJoin('v.sousIndicateur', 'si')
            ->join('v.periode', 'p')
            ->where('i.domaineEconomique = :domaine')
            ->andWhere('i.id IN (:inds)')
            ->setParameter('domaine', $domaine)
            ->setParameter('inds', $indicateurs);

                    // Prise en compte dynamique des sous-indicateurs s'ils sont sélectionnés
            if (!empty($sousIndicateurs)) {
                $qb->andWhere('si.id IN (:sousInds)')
                ->setParameter('sousInds', $sousIndicateurs);
            }

            // Filtre sur les années (via l'extraction de la date)
            if ($anneeDebut) $qb->andWhere('YEAR(p.dateDebut) >= :start')->setParameter('start', $anneeDebut);
            if ($anneeFin) $qb->andWhere('YEAR(p.dateDebut) <= :end')->setParameter('end', $anneeFin);

            return $qb->groupBy("i.id, si.id, periode_libelle")
                    ->orderBy('p.dateDebut', 'ASC')
                    ->getQuery()
                    ->getArrayResult();
        }*/
    
    /**
     * Identifie les types de périodes (Mensuelle, Trimestrielle...) contenant des données pour ces indicateurs
     */
    public function findAvailableFrequenciesForIndicateurs(array $indicateurIds): array
    {
        $results = $this->createQueryBuilder('v')
            ->select('DISTINCT p.typePeriode')
            ->join('v.periode', 'p')
            ->where('v.indicateur IN (:ids)')
            ->setParameter('ids', $indicateurIds)
            ->getQuery()
            ->getScalarResult();
            
        return array_column($results, 'typePeriode');
    }

    /**
     * Effectue le calcul d'agrégation à la volée
     */
    public function findAggregatedData(
        $domaine, 
        $indicateurs, 
        $frequenceCible, 
        $anneeDebut, 
        $anneeFin, 
        $sousIndicateurs = [], 
        $typeCalcul = 'SUM',
        $frequenceSource = null // Reçoit la fréquence source à agréger
    ) {
        $qb = $this->createQueryBuilder('v');

        // Note : Utilisation d'un système de repli si la fonction QUARTER() n'est pas installée
        $formuleLabel = match ($frequenceCible) {
            'Annuelle' => "YEAR(p.dateDebut)",
            'Semestrielle' => "CONCAT(YEAR(p.dateDebut), ' - Semestre ', IF(MONTH(p.dateDebut) <= 6, '1', '2'))",
            'Trimestrielle' => "CONCAT(YEAR(p.dateDebut), ' - Trimestre ', IF(MONTH(p.dateDebut) <= 3, '1', IF(MONTH(p.dateDebut) <= 6, '2', IF(MONTH(p.dateDebut) <= 9, '3', '4'))))",
            default => "p.libelle"
        };

        $qb->select('i.libelle AS ind_libelle', 'si.libelle AS sous_ind_libelle')
           ->addSelect("$formuleLabel AS periode_libelle")
           ->addSelect("$typeCalcul(v.valeur) AS valeur") 
           ->addSelect('COUNT(v.id) AS nb_present') 
           ->addSelect("GROUP_CONCAT(p.libelle SEPARATOR ', ') AS liste_periodes")
           ->join('v.indicateur', 'i')
           ->leftJoin('v.sousIndicateur', 'si')
           ->join('v.periode', 'p')
           ->where('i.domaineEconomique = :domaine')
           ->andWhere('i.id IN (:inds)')
           ->setParameter('domaine', $domaine)
           ->setParameter('inds', $indicateurs);

        // Filtre essentiel pour ne cibler que les données de la fréquence source retenue
        if ($frequenceSource !== null) {
            $qb->andWhere('p.typePeriode = :freqSource')
               ->setParameter('freqSource', $frequenceSource);
        }

        if (!empty($sousIndicateurs)) {
            $qb->andWhere('si.id IN (:sousInds)')
               ->setParameter('sousInds', $sousIndicateurs);
        }

        if ($anneeDebut) $qb->andWhere('YEAR(p.dateDebut) >= :start')->setParameter('start', $anneeDebut);
        if ($anneeFin) $qb->andWhere('YEAR(p.dateDebut) <= :end')->setParameter('end', $anneeFin);

        // Utilisation de MIN(p.dateDebut) pour contourner le SQL Strict Mode du GROUP BY
        return $qb->groupBy("i.id, si.id, periode_libelle")
                  ->orderBy('MIN(p.dateDebut)', 'ASC')
                  ->getQuery()
                  ->getArrayResult();
    }






}