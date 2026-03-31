<?php

namespace App\Repository;

use App\Entity\SousIndicateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SousIndicateur>
 */
class SousIndicateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SousIndicateur::class);
    }

    //    /**
    //     * @return SousIndicateur[] Returns an array of SousIndicateur objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('s.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?SousIndicateur
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    public function findByIndicateurs(array $indicateurs): array
    {
    return $this->createQueryBuilder('s')
        ->andWhere('s.indicateur IN (:indicateurs)')
        ->setParameter('indicateurs', $indicateurs)
        ->orderBy('s.ordreAffichage', 'ASC')
        ->getQuery()
        ->getResult();
    }

}
