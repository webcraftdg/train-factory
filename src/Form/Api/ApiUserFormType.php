<?php

namespace App\Form\Api;

use App\Entity\Organization;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ApiUserFormType extends AbstractType
{

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = ($options['is_super_admin']) ?? false;
        $isAdmin = ($options['is_admin']) ?? false;
        $builder
            ->add('email')
            ->add('lastname')
            ->add('firstname');
            $builder->add('role', ChoiceType::class, [
                'multiple' => false,
                'choices' => User::getAvailableRoles($isSuperAdmin),
                'data' =>  User::ROLE_COACH
            ]);
            $builder->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'Mot de passe'],
                'second_options' => ['label' => 'Confirmation du mot de passe'],
                'invalid_message' => 'Les mots de passe ne correspondent pas.',
                'mapped' => true,
            ]);
        if ($isSuperAdmin === true) {
            $builder->add('organization', EntityType::class, [
                'class' => Organization::class,
                'required' => false
            ])
            ->add('plainOrganization', TextType::class, [
                 'required' => false,
            ]);
        }
        if ($isAdmin === true || $isSuperAdmin === true) {
            $builder->add('active', CheckboxType::class, ['required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_protection' => false,
            'is_super_admin' => false,
            'is_admin' => false,
            'validation_groups' => ['Default'],
        ]);
        $resolver->setAllowedTypes('is_super_admin', 'bool');
    }
}
