<?php

namespace App\Controller;

use App\Entity\DomaineEconomique;
use App\Form\DomaineEconomiqueType;
use App\Repository\DomaineEconomiqueRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;



#[IsGranted('ROLE_ADMIN')]
#[Route('/domaine/economique')]
final class DomaineEconomiqueController extends AbstractController
{
    #[Route(name: 'app_domaine_economique_index', methods: ['GET'])]
    public function index(DomaineEconomiqueRepository $domaineEconomiqueRepository): Response
    {
        return $this->render('domaine_economique/index.html.twig', [
            'domaine_economiques' => $domaineEconomiqueRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_domaine_economique_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $domaineEconomique = new DomaineEconomique();
        $form = $this->createForm(DomaineEconomiqueType::class, $domaineEconomique);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($domaineEconomique);
            $entityManager->flush();

            return $this->redirectToRoute('app_domaine_economique_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('domaine_economique/new.html.twig', [
            'domaine_economique' => $domaineEconomique,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_domaine_economique_show', methods: ['GET'])]
    public function show(DomaineEconomique $domaineEconomique): Response
    {
        return $this->render('domaine_economique/show.html.twig', [
            'domaine_economique' => $domaineEconomique,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_domaine_economique_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, DomaineEconomique $domaineEconomique, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(DomaineEconomiqueType::class, $domaineEconomique);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_domaine_economique_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('domaine_economique/edit.html.twig', [
            'domaine_economique' => $domaineEconomique,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_domaine_economique_delete', methods: ['POST'])]
    public function delete(Request $request, DomaineEconomique $domaineEconomique, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$domaineEconomique->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($domaineEconomique);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_domaine_economique_index', [], Response::HTTP_SEE_OTHER);
    }
}
