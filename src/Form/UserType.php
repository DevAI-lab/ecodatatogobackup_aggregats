<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\DomaineEconomique;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType; // IMPORTANT
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse Email',
                'attr' => ['placeholder' => 'ex: jean.dupont@economie.gouv']
            ])
            ->add('roles', ChoiceType::class, [
                'label' => 'Rôles / Habilitations',
                'choices' => [
                    'Économiste (Accès restreint)' => 'ROLE_ECONOMIST',
                    'Manager (Validation)' => 'ROLE_MANAGER',
                    'Administrateur (Gestion totale)' => 'ROLE_ADMIN',
                ],
                'multiple' => true,   // IMPORTANT : roles est un tableau
                'expanded' => true,   // Affiche des cases à cocher au lieu d'une liste déroulante
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe',
                'required' => $options['data']->getId() ? false : true, // Facultatif en édition
                'mapped' => false, // On ne lie pas ce champ directement à l'entité
                    'attr' => [
                                'placeholder' => 'Laisser vide pour ne pas modifier',
                                'class' => 'appearance-none rounded-lg relative block w-full px-3 py-3 border border-gray-300'
                        ]
            ])
            ->add('nom')
            ->add('prenom')
            // Ce champ gère la relation avec tes domaines
            ->add('domaines', EntityType::class, [
                'class' => DomaineEconomique::class,
                'choice_label' => 'libelle', // Ou le nom du champ dans ton entité Domaine
                'multiple' => true,
                'expanded' => true,
            ])

            // src/Form/UserType.php
            ->add('isActive', \Symfony\Component\Form\Extension\Core\Type\CheckboxType::class, [
                'label' => 'Compte Actif',
                'required' => false,
                'attr' => ['class' => 'w-5 h-5 text-blue-600 rounded']
            ])

        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}