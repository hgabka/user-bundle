<?php

namespace Hgabka\UserBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The new password twice, optionally after the current one.
 */
class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['current_password']) {
            $builder->add('current', PasswordType::class, [
                'label' => 'hg_user.password.current',
                'attr' => ['autocomplete' => 'current-password'],
            ]);
        }

        $builder->add('plain', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'hg_user.password.mismatch',
            'options' => ['attr' => ['autocomplete' => 'new-password']],
            'first_options' => ['label' => 'hg_user.password.new'],
            'second_options' => ['label' => 'hg_user.password.repeat'],
        ]);
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['current_password' => false]);
        $resolver->setAllowedTypes('current_password', 'bool');
    }
}
