<?php

namespace App\Repository;

use App\Entity\Indicateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\DomaineEconomique;

/**
 * @extends ServiceEntityRepository<Indicateur>
 */
class IndicateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Indicateur::class);
    }

  public function findActiveFrequencesByDomaine(DomaineEconomique $domaine): array
{
    return $this->createQueryBuilder('i')
        ->select('DISTINCT i.frequence')
        ->where('i.domaine = :domaine')
        ->setParameter('domaine', $domaine)
        ->getQuery()
        ->getSingleColumnResult(); // Retourne un tableau simple : ['Annuelle', 'Mensuelle']
}


}
