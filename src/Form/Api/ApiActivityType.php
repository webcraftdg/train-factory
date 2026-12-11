<?php

namespace App\Form\Api;

use App\Entity\User;
use App\Enum\Visibility;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ApiActivityType extends AbstractType
{
    public function __construct(private Security $security)
    {}
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);

        $builder
            ->add('id', IntegerType::class, [  'required' => false,])
            ->add('name', TextType::class, [])
            ->add('description', TextareaType::class, [ 'required' => false])
            ->add('objective', TextareaType::class, ['required' => false])
            ->add('instruction', TextareaType::class, ['required' => false])
            ->add('duration', TextType::class, ['label' => 'Durée'])
            ->add('visibility', EnumType::class, [
                'class' => Visibility::class,
                'multiple' => false,
                'expanded' => false,
                'choices' => $isSuperAdmin  ? Visibility::cases() : [Visibility::PRIVATE, Visibility::ORGANIZATION],
            ])
            ->add('hydration', CheckboxType::class, [
                'required' => false
            ])->add('separatorAfter', CheckboxType::class, [
                'required' => false
            ])->add('exercises', CollectionType::class, [
                'entry_type' => ApiExerciseType::class,
                'mapped' => false,
                'allow_add' => true,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => false,
            'validation_groups' => ['Default'],
            'extra_fields_message' => 'Champs non autorisés : {{ extra_fields }}.',
        ]);
    }
}
