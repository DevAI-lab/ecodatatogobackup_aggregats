<?php

namespace App\Security\Voter;

use App\Entity\DomaineEconomique;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote; // Importation nécessaire

/**
 * Le Voter décide si un utilisateur a le droit d'accéder à un domaine spécifique.
 */
class DomaineVoter extends Voter
{
    // L'attribut que nous utiliserons dans les contrôleurs
    public const IMPORT = 'DOMAINE_IMPORT';

    /**
     * Étape 1 : Est-ce que ce Voter doit s'activer ?
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        // On s'active si l'attribut est 'DOMAINE_IMPORT' et si l'objet est un Domaine
        return $attribute === self::IMPORT && $subject instanceof DomaineEconomique;
    }

    /**
     * Étape 2 : Si oui, est-ce qu'on donne l'accès ?
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        // Si l'utilisateur n'est pas connecté, on refuse tout
        if (!$user instanceof User) {
            return false;
        }

        // 1. Hiérarchie : L'ADMIN et le MANAGER ont un accès total (Omnipotence)
        if (in_array('ROLE_MANAGER', $user->getRoles()) || in_array('ROLE_ADMIN', $user->getRoles())) {
            return true;
        }

        // 2. Périmètre : Pour l'ÉCONOMISTE, on vérifie la relation ManyToMany
        /** @var DomaineEconomique $domaine */
        $domaine = $subject;

        // La méthode contains() de Doctrine vérifie si l'objet est dans la collection
        return $user->getDomaines()->contains($domaine);
    }
}