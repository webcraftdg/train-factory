<?php

namespace App\Form;

use App\Entity\Organization;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RegistrationFormType extends AbstractType
{
    public function __construct(
        private Security $security
    ) {}

    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $isSuperAdmin = $this->security
            ->isGranted(User::ROLE_SUPER_ADMIN);

        $user = $this->security->getUser();
        $isEdit = $options['is_edit'];

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Email'
            ])
            ->add('lastname', TextType::class, [
                'label' => 'Nom',
                'required' => true
            ])
            ->add('firstname', TextType::class, [
                'label' => 'Prénom',
                'required' => true
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Activer cet utilisateur',
                'required' => false
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'required' => !$isEdit,
                'first_options' => [
                    'label' => 'Mot de passe'
                ],
                'second_options' => [
                    'label' => 'Confirmation du mot de passe'
                ],
                'invalid_message' => 'Les mots de passe ne correspondent pas.',
                'mapped' => true,
            ])
            ->add('role', ChoiceType::class, [
                'label' => 'Rôle',
                'multiple' => false,
                'expanded' => false,
                'choices' => User::getAvailableRoles($isSuperAdmin),
                'placeholder' => 'Sélectionner un rôle',
                'disabled' => !$isSuperAdmin,
                'required' => true
            ])
            ->add('organization', EntityType::class, [
                'label' => 'Organisation',
                'class' => Organization::class,
                'choice_label' => 'name',
                'placeholder' => 'Sélectionner une organisation',
                'required' => false,
                'disabled' => !$isSuperAdmin,
                'query_builder' => function (
                    OrganizationRepository $repository
                ) use ($user) {
                    return $repository
                        ->createQueryFindWithConditions($user);
                }
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => User::class,
            'user' => null,
            'is_edit' => false,
            'validation_groups' => static function (
                Options $options
            ): array {
                return [
                    'Default',
                    'user:organization',
                    $options['is_edit']
                        ? 'user:update'
                        : 'user:create'
                ];
            }
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
