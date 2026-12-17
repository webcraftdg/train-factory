<?php

namespace App\Form;

use App\Entity\Session;
use App\Entity\SessionPlanning;
use App\Entity\User;
use App\Enum\Visibility;
use App\Repository\SessionRepository;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SessionPlanningType extends AbstractType
{
     public function __construct(private Security $security)
    {}
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);

        $user = $options['user'] ?? null;
        $builder
            ->add('visibility', EnumType::class, [
                'class' => Visibility::class,
                'label' => 'Visibilité',
                'multiple' => false,
                'expanded' => false,
                'choices' => $isSuperAdmin  ? Visibility::cases() : [Visibility::PRIVATE, Visibility::ORGANIZATION],
            ])->add('date', DateType::class,
            [
                'label' => 'Date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => [
                    'data-controller' => 'datepicker'
                ],

            ])->add('comment', TextareaType::class, ['label' => 'Commentaire'])
            ->add('session', EntityType::class, [
                'class' => Session::class,
                'label'  => 'Choix de la Séance',
                'placeholder' => 'Sélectionner une séance',
                'choice_label' => fn (Session $session): string => (string) $session,
                'query_builder' => function (SessionRepository $repository) use ($user){
                        return $repository->createQueryFindWithConditions($user);
                },
                'multiple' => false,
                'expanded' => false,
                'required' => true,
                'by_reference' => false,
            ])/*
            ->add('user', EntityType::class, [
                'class' => User::class,
                'label'  => 'Choix d\'un utilisateur',
                'choice_label' => fn (User $user): string => (string) $user,
                'query_builder' => function (UserRepository $repository){
                        return $repository->createQueryFindWithConditions();
                },
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'by_reference' => false,
            ])*/
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SessionPlanning::class,
            'user' => null
        ]);
    }
}
