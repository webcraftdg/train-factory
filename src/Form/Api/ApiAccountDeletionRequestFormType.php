<?php

namespace App\Form\Api;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;

class ApiAccountDeletionRequestFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('confirmed', CheckboxType::class, [
                'required' => true,
                'constraints' => [
                    new IsTrue(
                        message: 'Vous devez confirmer la suppression de votre compte.'
                    )
                ]
            ])->add('deleteOrganization', CheckboxType::class, [
                'required' => false,
            ])->add('deleteOrganizationUsers', CheckboxType::class, [
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => false,
            'validation_groups' => ['Default'],
        ]);
    }
}
