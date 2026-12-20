<?php

namespace App\Form\Api;

use App\Entity\Session;
use App\Entity\User;
use App\Enum\Visibility;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ApiSessionPlanningType extends AbstractType
{
     public function __construct(private Security $security)
    {}
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);

        $builder
            ->add('id', IntegerType::class, [  'required' => false,])
            ->add('visibility', EnumType::class, [
                'class' => Visibility::class,
                'multiple' => false,
                'expanded' => false,
                'choices' => $isSuperAdmin  ? Visibility::cases() : [Visibility::PRIVATE, Visibility::ORGANIZATION],
            ])->add('date', DateType::class,
            [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',

            ])->add('comment', TextareaType::class)
            ->add('session', EntityType::class, [
                'class' => Session::class,
                'multiple' => false,
                'required' => true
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
