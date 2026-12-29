<?php

namespace App\Form;

use App\Enum\DurationUnit;
use App\Model\SessionOptions;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SessionOptionsType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void
    {
        $builder
            ->add('showGreeting', CheckboxType::class, [
                'label' => 'Afficher le salut ou une formule d’accueil',
                'required' => false,
            ])
            ->add('greetingLabel', TextType::class, [
                'label' => 'Intitulé',
                'required' => false,
                'empty_data' => '',
            ])
            ->add('durationUnit', EnumType::class, [
                'label' => 'Unité de durée',
                'class' => DurationUnit::class,
                'choice_label' => fn (DurationUnit $unit) => $unit->getLabel(),
                'required' => true,
                'empty_data' => DurationUnit::MINUTE->value,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SessionOptions::class,
        ]);
    }
}
