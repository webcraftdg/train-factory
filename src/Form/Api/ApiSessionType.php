<?php

namespace App\Form\Api;

use App\Entity\User;
use App\Enum\Visibility;
use App\Form\SessionOptionsType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ApiSessionType extends AbstractType
{
    public function __construct(private Security $security)
    {}
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);

        $builder
            ->add('id', IntegerType::class, [  'required' => false,])
            ->add('name', TextType::class, ['required' => true])
            ->add('description', TextareaType::class, ['required' => false])
            ->add('target', TextType::class, ['required' => true])
            ->add('options', SessionOptionsType::class, [
                'required' => false,
                'by_reference' => false,
                'error_bubbling' => false,
            ])
            ->add('blocks', CollectionType::class, [
                'entry_type' => ApiBlockType::class,
                'mapped' => false,
                'allow_add' => true,
                'required' => false,
            ]);
            $builder->add('visibility', EnumType::class, [
                'class' => Visibility::class,
                'multiple' => false,
                'expanded' => false,
                'choices' => $isSuperAdmin  ? Visibility::cases() : [Visibility::PRIVATE, Visibility::ORGANIZATION],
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
