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

#[Route('/admin')]
class AdminImportController extends AbstractController
{
    #[Route('/import-donnees', name: 'admin_import_data')]
    public function index(Request $request, SmartImportService $importService, EntityManagerInterface $em, DomaineEconomiqueRepository $domaineRepo): Response
    {
        // 1. Création du formulaire avec le choix du domaine
        $form = $this->createFormBuilder()
            ->add('domaine', EntityType::class, [
                'class' => DomaineEconomique::class,
                'choice_label' => 'libelle', // On affiche le nom du domaine
                'label' => '1. Sélectionnez le domaine concerné',
                'placeholder' => '--- Choisir un domaine ---',
                'attr' => ['class' => 'block w-full text-sm text-gray-900 border border-gray-300 rounded-lg bg-gray-50 p-2.5 mb-4']
            ])
            ->add('fichier_csv', FileType::class, [
                'label' => '2. Sélectionnez le fichier CSV',
                'mapped' => false,
                'required' => true,
                'attr' => ['class' => 'block w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 p-2.5']
            ])
            ->add('importer', SubmitType::class, [
                'label' => '🚀 Lancer l\'importation intelligente',
                'attr' => ['class' => 'text-white bg-green-700 hover:bg-green-800 focus:ring-4 focus:ring-green-300 font-medium rounded-lg text-sm px-5 py-2.5 mt-4 w-full']
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fichierUpload = $form->get('fichier_csv')->getData();
            $domaineSelectionne = $form->get('domaine')->getData(); // Récupère l'objet DomaineEconomique

            if ($fichierUpload && $domaineSelectionne) {
                try {
                    // On passe maintenant le domaine au service !
                    $rapport = $importService->importerFichier(
                        $fichierUpload->getPathname(), 
                        $domaineSelectionne
                    );

                    // --- GESTION DES MESSAGES DE RETOUR ---
                    
                    // Succès global
                    $this->addFlash('success', "Importation terminée : " . $rapport['succes'] . " valeurs enregistrées.");

                    // Affichage des créations automatiques (Indicateurs / Sous-Indicateurs)
                    if (!empty($rapport['avertissements'])) {
                        foreach($rapport['avertissements'] as $av) {
                            $this->addFlash('info', $av); // "info" ou "warning"
                        }
                    }

                    // Affichage des erreurs de ligne (format, etc.)
                    if (!empty($rapport['erreurs'])) {
                        foreach($rapport['erreurs'] as $err) {
                            $this->addFlash('danger', $err);
                        }
                    }

                    return $this->redirectToRoute('admin_import_data');

                } catch (\Exception $e) {
                    $this->addFlash('danger', "Erreur critique lors de l'import : " . $e->getMessage());
                }
            }
        }

        return $this->render('admin/import.html.twig', [
            'domaines' => $domaineRepo->findAll(),
            'form' => $form->createView(),
        ]);
    }

}