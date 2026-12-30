<?php

namespace Hgabka\UserBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

class ResetRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('identifier', TextType::class, [
            'label' => 'hg_user.resetting.identifier',
            'attr' => ['autocomplete' => 'username', 'maxlength' => 180],
        ]);
    }
}
