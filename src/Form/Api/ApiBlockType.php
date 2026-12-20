<?php

namespace App\Form\Api;

use App\Entity\Block;
use App\Entity\User;
use App\Enum\Visibility;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ApiBlockType extends AbstractType
{
    public function __construct(private Security $security)
    {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);
        $builder
            ->add('id', IntegerType::class, [  'required' => false,])
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('description', TextareaType::class, ['label' => 'Description'])
            ->add('objective', TextareaType::class, ['label' => 'Objectif', 'required' => false])
            ->add('instruction', TextareaType::class, ['label' => 'Consigne', 'required' => false])
            ->add('visibility', EnumType::class, [
                'class' => Visibility::class,
                'multiple' => false,
                'expanded' => false,
                'choices' => $isSuperAdmin  ? Visibility::cases() : [Visibility::PRIVATE, Visibility::ORGANIZATION],
            ])
            ->add('activities', CollectionType::class, [
                'entry_type' => ApiActivityType::class,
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
        ]);
    }
}
