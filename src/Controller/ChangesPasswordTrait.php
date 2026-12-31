<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Security\PasswordManager;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The change of one's own password: on its own page, and on the profile.
 */
trait ChangesPasswordTrait
{
    /**
     * A submitted and valid form of NewPasswordType with the current password.
     *
     * @throws InvalidArgumentException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     *
     * @return bool false: the form got the errors
     */
    private function changeOwnPassword(FormInterface $form, AbstractUser $user, PasswordManager $passwordManager, TranslatorInterface $translator): bool
    {
        $plain = (string) $form->get('plain')->getData();

        if (!$passwordManager->isCurrentPassword($user, (string) $form->get('current')->getData())) {
            $form->get('current')->addError(new FormError($translator->trans('hg_user.password.wrong_current')));

            return false;
        }

        if ([] !== $errors = $passwordManager->validate($user, $plain)) {
            foreach ($errors as $error) {
                $form->get('plain')->get('first')->addError(new FormError($translator->trans($error, $passwordManager->getPolicy()->getTranslationParameters())));
            }

            return false;
        }

        $passwordManager->change($user, $plain);

        return true;
    }
}
