<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

#[Route('/admin/user')]
#[IsGranted('ROLE_ADMIN')] // Sécurité globale pour tout le contrôleur
final class UserController extends AbstractController
{
    #[Route('', name: 'app_admin_user_index', methods: ['GET'])]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('admin/user/index.html.twig', [
            'users' => $userRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_admin_user_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request, 
        EntityManagerInterface $entityManager, 
        UserPasswordHasherInterface $passwordHasher,
        ResetPasswordHelperInterface $resetPasswordHelper, 
        MailerInterface $mailer 
        
        ): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
        // 1. On définit un mot de passe aléatoire temporaire très complexe
        $tempPassword = bin2hex(random_bytes(20));
        $user->setPassword($passwordHasher->hashPassword($user, $tempPassword));
        
        // 2. Le compte est inactif par défaut
        $user->setIsActive(false);

        $entityManager->persist($user);
        $entityManager->flush();

        // 3. GÉNÉRATION DU LIEN D'ACTIVATION
        try {
            $resetToken = $resetPasswordHelper->generateResetToken($user);
            
            // 4. ENVOI DU MAIL
            $email = (new TemplatedEmail())
                ->from(new Address('ton_email@gmail.com', 'Mémo World Admin'))
                ->to($user->getEmail())
                ->subject('Activation de votre compte Mémo World')
                ->htmlTemplate('emails/activation.html.twig')
                ->context([
                    'resetToken' => $resetToken,
                    'user' => $user,
                ]);

            $mailer->send($email);
            $this->addFlash('success', 'Utilisateur créé. Un mail d\'activation a été envoyé.');

        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de l\'envoi du mail : ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_admin_user_index');
    }

        return $this->render('admin/user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_user_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response
    {
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
        $plainPassword = $form->get('plainPassword')->getData(); // ou le nom de ton champ
            if (!empty($plainPassword)) {
                    $user->setPassword(
                    $passwordHasher->hashPassword($user, $plainPassword)
            );
        }
            $entityManager->flush();

            return $this->redirectToRoute('app_admin_user_index', [], Response::HTTP_SEE_OTHER);
        }

        // On utilise le même template que pour la création (gain de temps !)
        return $this->render('admin/user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_user_delete', methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$user->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($user);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_admin_user_index', [], Response::HTTP_SEE_OTHER);
    }
}