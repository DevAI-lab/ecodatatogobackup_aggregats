<?php

namespace App\Controller;

use App\Entity\DomaineEconomique;
use App\Repository\DomaineEconomiqueRepository;
use App\Service\SmartImportService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;


// src/Controller/AdminImportController.php

#[Route('/admin')]
class AdminImportController extends AbstractController
{
    #[Route('/import-donnees', name: 'admin_import_data')]
    public function index(
        Request $request, 
        SmartImportService $importService, 
        EntityManagerInterface $em, 
        DomaineEconomiqueRepository $domaineRepo
    ): Response {
        set_time_limit(300);
        $form = $this->createFormBuilder()
            ->add('domaine', EntityType::class, [
                'class' => DomaineEconomique::class,
                'choice_label' => 'libelle',
                'label' => '1. Sélectionnez le domaine concerné',
                'placeholder' => '--- Choisir un domaine ---',
                'attr' => ['class' => 'block w-full text-sm text-gray-900 border border-gray-300 rounded-lg bg-gray-50 p-2.5 mb-4']
            ])
            ->add('fichier', FileType::class, [
                'label' => '2. Sélectionnez le fichier (CSV ou Excel)',
                'mapped' => false,
                'required' => true,
                'attr' => ['class' => 'block w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 p-2.5']
            ])
            ->add('importer', SubmitType::class, [
                'label' => 'Lancer l\'importation ',
                'attr' => ['class' => 'text-white bg-green-700 hover:bg-green-800 focus:ring-4 focus:ring-green-300 font-medium rounded-lg text-sm px-5 py-2.5 mt-4 w-full']
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fichierUpload = $form->get('fichier')->getData();
            $domaineSelectionne = $form->get('domaine')->getData();

            if ($fichierUpload && $domaineSelectionne) {
                try {
                    // Analyse de l'extension pour le service
                    $extension = $fichierUpload->getClientOriginalExtension();
                    
                    $rapport = $importService->importerFichier(
                        $fichierUpload->getPathname(), 
                        $domaineSelectionne,
                        $extension,
                        false // On passe l'extension au service
                    );

                    // --- CRÉATION DE L'HISTORIQUE ---
                    // On enregistre qui a fait quoi
                    // Dans AdminImportController.php
                    $history = new \App\Entity\ImportLog();
                    $history->setDateOperation(new \DateTimeImmutable());
                    $history->setAuteur($this->getUser());
                    $history->setDomaine($domaineSelectionne); 
                    $history->setType($rapport['erreurs'] ? 'Partiel' : 'Succès'); // Utilise setType 

                    // On transforme le rapport en texte pour le champ message 
                    $infoMessage = "Fichier: " . $fichierUpload->getClientOriginalName() . " | Succès: " . $rapport['succes']  . " | Erreurs : " . count($rapport['erreurs']);
                    $history->setMessage($infoMessage); 

                    $em->persist($history);

                    // Flash messages (Ton code original est parfait ici)
                    $this->addFlash('success', "Importation terminée : " . $rapport['succes'] . " valeurs enregistrées.");
                    
                    return $this->redirectToRoute('admin_import_data');

                } catch (\Exception $e) {
                    $this->addFlash('danger', "Erreur critique : " . $e->getMessage());
                }
            }
        }

        return $this->render('admin/import.html.twig', [
            'form' => $form->createView(),
            // On peut ajouter les 5 derniers imports pour l'admin ici
            'recent_imports' => $em->getRepository(\App\Entity\ImportLog::class)->findBy([], ['dateOperation' => 'DESC'], 5)
        ]);
    }

    #[Route('/import/historique', name: 'app_import_history')]
    #[IsGranted('ROLE_MANAGER')] 
    public function history(EntityManagerInterface $em): Response
    {
        // On utilise ImportLog et le champ dateOperation défini dans ton entité 
        $history = $em->getRepository(\App\Entity\ImportLog::class)->findBy([], ['dateOperation' => 'DESC']);

        return $this->render('admin/import_history.html.twig', [
            'history' => $history
        ]);
    }

}