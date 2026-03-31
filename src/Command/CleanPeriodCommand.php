<?php


namespace App\Command;

use App\Entity\Periode;
use App\Entity\ValeurIndicateur; // Remplace par le nom de ton entité qui contient les données
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:clean-periodes')]
class CleanPeriodCommand extends Command
{
    private $em;

    public function __construct(EntityManagerInterface $em)
    {
        parent::__construct();
        $this->em = $em;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $repoPeriode = $this->em->getRepository(Periode::class);

        // 1. On récupère les groupes de doublons basés sur les dates
        // Modifie cette partie dans ton execute()
            $query = $this->em->createQuery(
                'SELECT p.dateDebut, p.dateFin, COUNT(p.id) as nb 
                FROM App\Entity\Periode p 
                GROUP BY p.dateDebut, p.dateFin 
                HAVING COUNT(p.id) > 1' // On utilise COUNT(p.id) au lieu de l'alias 'nb'
            );
            $doublons = $query->getResult();

        foreach ($doublons as $groupe) {
            // 2. On récupère toutes les périodes ayant ces dates
            $periodes = $repoPeriode->findBy([
                'dateDebut' => $groupe['dateDebut'],
                'dateFin' => $groupe['dateFin']
            ], ['id' => 'ASC']); // On trie par ID pour garder le plus ancien

            $reference = array_shift($periodes); // Le premier devient la référence
            $io->info("Traitement de la période référence : " . $reference->getLibelle() . " (ID: " . $reference->getId() . ")");

            foreach ($periodes as $doublon) {
                // 3. Rediriger les données liées (Table Valeur / Donnee)
                // Remplace 'periode' par le nom du champ dans ton entité liée
                $this->em->createQuery(
                    'UPDATE App\Entity\ValeurIndicateur v SET v.periode = :ref WHERE v.periode = :doublon'
                )
                ->setParameter('ref', $reference)
                ->setParameter('doublon', $doublon)
                ->execute();

                // 4. Supprimer le doublon
                $this->em->remove($doublon);
                $io->writeln(" - Doublon ID " . $doublon->getId() . " supprimé.");
            }
        }

        $this->em->flush();
        $io->success('Nettoyage terminé ! Ta base est maintenant uniforme.');

        return Command::SUCCESS;
    }
}