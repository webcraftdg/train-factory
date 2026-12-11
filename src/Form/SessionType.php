<?php

namespace App\Form;

use App\Entity\Block;
use App\Entity\Session;
use App\Repository\BlockRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SessionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $options['user'] ?? null;
        $builder
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('description', TextareaType::class, ['label' => 'Description'])
            ->add('target', TextType::class, ['label' => 'Cible de la séance'])
            ->add('blockOrder', HiddenType::class, [
                'mapped' => false,
                'data' => json_encode($options['data']?->getBlockOrder() ?? [])
            ])
            ->add('blocks', EntityType::class, [
                'class' => Block::class,
                'label'  => 'Choix des blocs',
                'choice_label' => fn (Block $block): string => (string) $block,
                'query_builder' => function (BlockRepository $repository) use ($user){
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
            'data_class' => Session::class,
            'user' => null
        ]);
    }
}
