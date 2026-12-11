<?php

namespace App\Form;

use App\Entity\Activity;
use App\Entity\Block;
use App\Repository\ActivityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class BlockType extends AbstractType
{

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $options['user'] ?? null;
        $builder
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('description', TextareaType::class, ['label' => 'Description'])
            ->add('objective', TextareaType::class, ['label' => 'Objectif', 'required' => false])
            ->add('instruction', TextareaType::class, ['label' => 'Consigne', 'required' => false])
            ->add('activityOrder', HiddenType::class, [
                'mapped' => false,
                'data' => json_encode($options['data']?->getActivityOrder() ?? [])
            ])
            ->add('activities', EntityType::class, [
                'class' => Activity::class,
                'label'  => 'Choix des activités',
                'choice_label' => fn (Activity $activity): string => (string) $activity,
                'query_builder' => function (ActivityRepository $repository) use ($user){
                        return $repository->createQueryFindWithConditions($user);
                },
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'by_reference' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Block::class,
            'user' => null,
        ]);
    }
}
