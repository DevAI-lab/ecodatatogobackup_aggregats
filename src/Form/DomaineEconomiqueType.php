<?php

namespace App\Form;

use App\Entity\DomaineEconomique;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DomaineEconomiqueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code')
            ->add('libelle')
            ->add('description')
            ->add('actif')
            ->add('ordreAffichage')
            ->add('dateCreation', null, [
                'widget' => 'single_text',
            ])
            ->add('dateMiseAJour', null, [
                'widget' => 'single_text',
            ])
            ->add('typeGraphique')
            ->add('couleurGraphique')
            ->add('users', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'id',
                'multiple' => true,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DomaineEconomique::class,
        ]);
    }
}
