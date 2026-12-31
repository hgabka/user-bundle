<?php

namespace Hgabka\UserBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

final class TwoFactorEnableType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'hg_user.two_factor.code',
            'constraints' => [new NotBlank()],
            'attr' => ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric'],
        ]);
        if ($options['ask_password']) {
            $builder->add('current', PasswordType::class, [
                'label' => 'hg_user.password.current',
                'constraints' => [new NotBlank()],
                'attr' => ['autocomplete' => 'current-password'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('ask_password', true)->setAllowedTypes('ask_password', 'bool');
    }
}
