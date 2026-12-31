<?php

namespace Hgabka\UserBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * What users may change about themselves. The roles and the state of the account are not among it.
 */
class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_name']) {
            $builder->add('name', TextType::class, ['label' => 'hg_user.admin.field.name', 'required' => false, 'constraints' => [new Length(max: 255)]]);
        }

        $builder
            ->add('email', EmailType::class, ['label' => 'hg_user.admin.field.email', 'constraints' => [new NotBlank(), new Email(), new Length(max: 180)]])
            // the address is where a reset link goes: changing it needs more than an open session
            ->add('current', PasswordType::class, [
                'label' => 'hg_user.password.current',
                'required' => false,
                'help' => 'hg_user.profile.current_help',
                'attr' => ['autocomplete' => 'current-password'],
            ]);
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['with_name' => true]);
        $resolver->setAllowedTypes('with_name', 'bool');
    }
}
