<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    /**
     * Cette route avec le chemin '/' définit cette fonction comme 
     * la page d'accueil par défaut de tout votre site.
     */
   
        #[Route('/', name: 'app_home')] // La barre oblique seule signifie "Racine du site"
        public function index(): Response
        {
            return $this->render('home/index.html.twig');

        }
}