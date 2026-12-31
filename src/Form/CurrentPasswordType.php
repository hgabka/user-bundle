<?php

namespace Hgabka\UserBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Confirms with the password what an unattended browser must not be able to do.
 */
final class CurrentPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('current', PasswordType::class, [
            'label' => 'hg_user.password.current',
            'constraints' => [new NotBlank()],
            'attr' => ['autocomplete' => 'current-password'],
        ]);
    }
}
