<?php

namespace Hgabka\UserBundle\Admin;

use DateMalformedStringException;
use DateTimeImmutable;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\LastLoginUserInterface;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;
use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use Hgabka\UserBundle\Lock\LoginLock;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\TwoFactor\TwoFactorArea;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
use InvalidArgumentException;
use LogicException;
use Override;
use Random\RandomException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\DoctrineORMAdminBundle\Datagrid\ProxyQueryInterface as DoctrineProxyQueryInterface;
use Sonata\DoctrineORMAdminBundle\Filter\BooleanFilter;
use Sonata\DoctrineORMAdminBundle\Filter\StringFilter;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Service\Attribute\Required;

use const ENT_QUOTES;

/**
 * The users of the admin. A project extends it for the fields of its own user (hgabka_user.user_admin.class).
 *
 * @extends AbstractAdmin<AbstractUser>
 */
class UserAdmin extends AbstractAdmin
{
    protected UserManagerInterface $userManager;

    protected PasswordManager $passwordManager;

    protected UserAdminGuard $guard;

    private LoginLock $loginLock;

    private TwoFactorAreas $twoFactorAreas;

    private ?UrlGeneratorInterface $urlGenerator = null;

    /** what was typed as the temporary password of the form being saved */
    private ?string $temporaryPassword = null;

    #[Required]
    public function setUserServices(UserManagerInterface $userManager, PasswordManager $passwordManager, UserAdminGuard $guard): void
    {
        $this->userManager = $userManager;
        $this->passwordManager = $passwordManager;
        $this->guard = $guard;
    }

    #[Required]
    public function setLoginLock(LoginLock $loginLock): void
    {
        $this->loginLock = $loginLock;
    }

    /**
     * @throws DateMalformedStringException
     */
    public function getLockedUntil(AbstractUser $user): ?DateTimeImmutable
    {
        return $this->loginLock->lockedUntil($user);
    }

    public function canToggle(AbstractUser $user): bool
    {
        return $this->hasAccess('edit', $user) && $this->guard->canToggle($user);
    }

    #[Required]
    public function setTwoFactorAreas(TwoFactorAreas $areas): void
    {
        $this->twoFactorAreas = $areas;
    }

    /**
     * Whether the current user may take the second factor of the other one away; one's own is removed on one's own
     * page, with the password.
     */
    public function canResetTwoFactor(AbstractUser $user): bool
    {
        return $user instanceof TwoFactorUserInterface && $user->isTwoFactorEnabled() && !$this->guard->isSelf($user) && $this->hasAccess('edit', $user);
    }

    #[Required]
    public function setUrlGenerator(UrlGeneratorInterface $urlGenerator): void
    {
        $this->urlGenerator = $urlGenerator;
    }

    /**
     * @param AbstractUser $object
     */
    #[Override]
    public function toString(object $object): string
    {
        return (string) $object->getUsername();
    }

    /**
     * The label of a role: a translation, or the role itself.
     *
     * @throws InvalidArgumentException
     */
    public function getRoleLabel(string $role): string
    {
        $key = 'hg_user.role.' . $role;
        $label = $this->getTranslator()->trans($key, [], 'messages');

        return $label === $key ? $role : $label;
    }

    #[Override]
    protected function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return 'users';
    }

    #[Override]
    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'username';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    #[Override]
    protected function configureQuery(ProxyQueryInterface $query): ProxyQueryInterface
    {
        $query = parent::configureQuery($query);
        $hidden = $this->guard->hiddenUserIds();
        if ([] !== $hidden && $query instanceof DoctrineProxyQueryInterface) {
            $builder = $query->getQueryBuilder();
            $builder
                ->andWhere($builder->expr()->notIn(current($builder->getRootAliases()) . '.id', ':hg_user_hidden'))
                ->setParameter('hg_user_hidden', $hidden);
        }

        return $query;
    }

    #[Override]
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        // no export: the file would have the password hashes
        $collection->clearExcept(['list', 'create', 'edit', 'delete']);
        $collection->add('unlock', $this->getRouterIdParameter() . '/unlock', [], ['_method' => 'POST']);
        $collection->add('generatePassword', 'generate-password', [], ['_method' => 'GET']);
        $collection->add('resetTwoFactor', $this->getRouterIdParameter() . '/reset-two-factor', [], ['_method' => 'POST']);
        $collection->add('toggle', $this->getRouterIdParameter() . '/toggle', [], ['_method' => 'POST']);
    }

    #[Override]
    protected function configureBatchActions(array $actions): array
    {
        return [];
    }

    #[Override]
    protected function alterNewInstance(object $object): void
    {
        $object->setEnabled(true);
        $role = $this->guard->fixedRole();
        if (null !== $role) {
            $object->setRoles([$role]);
        }
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureListFields(ListMapper $list): void
    {
        $class = $this->getClass();

        $list
            ->add('username', null, ['label' => 'hg_user.admin.field.username'])
            ->add('email', null, ['label' => 'hg_user.admin.field.email']);
        if (method_exists($class, 'getName')) {
            $list->add('name', null, ['label' => 'hg_user.admin.field.name']);
        }
        $list
            ->add('roles', null, ['label' => 'hg_user.admin.field.roles', 'sortable' => false, 'template' => '@HgabkaUser/Admin/list_roles.html.twig'])
            ->add('enabled', 'boolean', ['label' => 'hg_user.admin.field.enabled', 'template' => '@HgabkaUser/Admin/list_enabled.html.twig']);
        if (is_a($class, LastLoginUserInterface::class, true)) {
            $list->add('lastLogin', null, ['label' => 'hg_user.admin.field.last_login', 'template' => '@HgabkaUser/Admin/list_last_login.html.twig']);
        }
        if (is_a($class, LoginLockUserInterface::class, true)) {
            $list->add('failedLogins', null, ['label' => 'hg_user.admin.field.locked', 'sortable' => false, 'template' => '@HgabkaUser/Admin/list_locked.html.twig']);
        }
        if (is_a($class, TwoFactorUserInterface::class, true) && $this->twoFactorAreas->get(TwoFactorArea::ADMIN)?->enabled) {
            $list->add('totpSecret', null, ['label' => 'hg_user.two_factor.column', 'sortable' => false, 'template' => '@HgabkaUser/Admin/list_two_factor.html.twig']);
        }
        $list->add(ListMapper::NAME_ACTIONS, null, ['label' => 'hg_user.admin.field.actions', 'actions' => ['edit' => [], 'delete' => []]]);
    }

    /**
     * @throws LogicException
     */
    #[Override]
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('username', StringFilter::class, ['label' => 'hg_user.admin.field.username'])
            ->add('email', StringFilter::class, ['label' => 'hg_user.admin.field.email']);
        if (method_exists($this->getClass(), 'getName')) {
            $filter->add('name', StringFilter::class, ['label' => 'hg_user.admin.field.name']);
        }
        $filter->add('enabled', BooleanFilter::class, ['label' => 'hg_user.admin.field.enabled']);
    }

    /**
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\InvalidArgumentException
     * @throws RandomException
     */
    #[Override]
    protected function configureFormFields(FormMapper $form): void
    {
        /** @var AbstractUser $user */
        $user = $this->getSubject();
        $new = null === $user->getId();
        // before the form is submitted: what the user is now
        $self = !$new && $this->guard->isSelf($user);
        $wasLastSuperAdmin = !$new && $this->guard->isLastSuperAdmin($user);
        $assignable = $this->guard->assignableRoles();
        $choose = null === $this->guard->fixedRole();
        // with rules of the assignment a new user gets one of the roles
        $roleRequired = $new && $choose && $this->guard->hasAssignmentRules();
        $untouchable = array_values(array_diff($new ? [] : $user->getRoles(), $assignable, [AbstractUser::ROLE_DEFAULT]));

        $this->temporaryPassword = null;

        $form
            ->with('user', ['class' => 'col-md-6', 'label' => 'hg_user.admin.block.user'])
                ->add('username', TextType::class, [
                    'label' => 'hg_user.admin.field.username',
                    'constraints' => [new NotBlank(), new Length(max: 180)],
                    'empty_data' => '',
                ])
                ->add('email', EmailType::class, [
                    'label' => 'hg_user.admin.field.email',
                    'constraints' => [new NotBlank(), new Email(), new Length(max: 180)],
                    'empty_data' => '',
                ]);
        if (method_exists($user, 'getName')) {
            $form->add('name', TextType::class, ['label' => 'hg_user.admin.field.name', 'required' => false, 'constraints' => [new Length(max: 255)]]);
        }
        $form
                ->add('enabled', CheckboxType::class, ['label' => 'hg_user.admin.field.enabled', 'required' => false, 'disabled' => $self])
            ->end()
            ->with('access', ['class' => 'col-md-6', 'label' => 'hg_user.admin.block.access', 'description' => $self ? $this->ownPasswordHint() : null]);
        if ($choose) {
            $form->add('roles', ChoiceType::class, [
                'label' => 'hg_user.admin.field.roles',
                'choices' => $assignable,
                'choice_label' => fn (string $role): string => $this->getRoleLabel($role),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                // one's own roles are changed by somebody else: nobody can lock themselves out
                'disabled' => $self,
                'help' => $self ? 'hg_user.admin.password.own_roles' : null,
                'constraints' => $roleRequired ? [new Count(min: 1, minMessage: $this->trans('hg_user.admin.error.role_required'))] : [],
            ]);
        }
        // one changes their own password on the page of the password change
        if (!$self) {
            $form->add('temporaryPassword', TextType::class, $this->temporaryPasswordOptions($new));
        }
        $form->end();

        $builder = $form->getFormBuilder();
        // the roles the current user may not give stay as they are
        if ($choose) {
            $builder->get('roles')->addModelTransformer(new CallbackTransformer(
                static fn (?array $roles): array => array_values(array_intersect($roles ?? [], $assignable)),
                static fn (?array $chosen): array => array_values(array_unique([...($chosen ?? []), ...$untouchable])),
            ));
        }
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($self, $wasLastSuperAdmin): void {
            $this->validateUser($event->getForm(), $self, $wasLastSuperAdmin);
        });
    }

    /**
     * @throws LogicException
     * @throws DateMalformedStringException
     */
    #[Override]
    protected function prePersist(object $object): void
    {
        $this->applyPassword($object);
    }

    /**
     * @throws LogicException
     * @throws DateMalformedStringException
     */
    #[Override]
    protected function preUpdate(object $object): void
    {
        $this->applyPassword($object);
    }

    /**
     * Instead of the password field on one's own account: where the own password is changed.
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws InvalidArgumentException
     */
    protected function ownPasswordHint(): ?string
    {
        // the profile, or without its route the page of the password change
        foreach (['hg_user_profile' => 'hg_user.profile.title', 'hg_user_password_change' => 'hg_user.password.change_title'] as $route => $label) {
            try {
                $url = $this->urlGenerator?->generate($route);
            } catch (RouteNotFoundException) {
                continue;
            }

            return null === $url ? null : sprintf(
                '%s <a href="%s">%s</a>',
                htmlspecialchars($this->trans('hg_user.admin.password.own'), ENT_QUOTES),
                htmlspecialchars($url, ENT_QUOTES),
                htmlspecialchars($this->trans($label), ENT_QUOTES),
            );
        }

        return null;
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     *
     * @return array<string, mixed>
     */
    protected function temporaryPasswordOptions(bool $new): array
    {
        $help = htmlspecialchars($this->trans($new ? 'hg_user.admin.password.help_new' : 'hg_user.admin.password.help_edit'), ENT_QUOTES);
        // a new one at every click, asked from the server: the rules of the password are there
        $button = sprintf(
            '<button type="button" class="btn btn-default btn-xs" data-url="%s" onclick="fetch(this.dataset.url, {headers: {\'X-Requested-With\': \'XMLHttpRequest\'}}).then((response) =&gt; response.json()).then((data) =&gt; this.closest(\'.form-group\').querySelector(\'input\').value = data.password)"><i class="fas fa-sync" aria-hidden="true"></i> %s</button>',
            htmlspecialchars($this->generateUrl('generatePassword'), ENT_QUOTES),
            htmlspecialchars($this->trans('hg_user.admin.password.generate'), ENT_QUOTES),
        );

        $options = [
            'label' => 'hg_user.admin.field.temporary_password',
            'mapped' => false,
            'required' => $new,
            'constraints' => $new ? [new NotBlank()] : [],
            'attr' => ['autocomplete' => 'off'],
            'help' => $button . '<br>' . $help,
            'help_html' => true,
        ];
        if ($new) {
            $options['data'] = $this->passwordManager->generate();
        }

        return $options;
    }

    /**
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    protected function validateUser(FormInterface $form, bool $self, bool $wasLastSuperAdmin): void
    {
        /** @var AbstractUser $user */
        $user = $form->getData();

        foreach (['username' => $user->getUsername(), 'email' => $user->getEmail()] as $field => $value) {
            $other = null === $value || '' === $value ? null : $this->userManager->findUserBy([$field => $value]);
            if ($other instanceof AbstractUser && $other->getId() !== $user->getId()) {
                $form->get($field)->addError(new FormError($this->trans('hg_user.admin.error.' . $field . '_taken')));
            }
        }

        if ($wasLastSuperAdmin && (!$user->isEnabled() || !$this->guard->isSuperAdmin($user))) {
            ($form->has('roles') ? $form->get('roles') : $form)->addError(new FormError($this->trans('hg_user.admin.error.last_super_admin')));
        } elseif ($self && !$user->isEnabled()) {
            $form->addError(new FormError($this->trans('hg_user.admin.error.disable_self')));
        }

        if (!$form->has('temporaryPassword')) {
            return;
        }
        $password = (string) $form->get('temporaryPassword')->getData();
        if ('' === $password) {
            return;
        }

        $policy = $this->passwordManager->getPolicy();
        foreach ($policy->getViolations($password) as $rule) {
            $form->get('temporaryPassword')->addError(new FormError($this->trans('hg_user.password.violation.' . $policy->getTranslationName($rule), $policy->getTranslationParameters())));
        }
        $this->temporaryPassword = $password;
    }

    /**
     * @throws LogicException
     * @throws DateMalformedStringException
     */
    private function applyPassword(AbstractUser $user): void
    {
        $password = $this->temporaryPassword;
        $this->temporaryPassword = null;
        if (null === $password) {
            return;
        }

        if ($user instanceof PasswordLifecycleUserInterface) {
            $this->passwordManager->setTemporary($user, $password);
        } else {
            $user->setPlainPassword($password);
            $this->userManager->updatePassword($user);
        }
    }

    /**
     * @param array<string, int|string> $parameters
     *
     * @throws InvalidArgumentException
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->getTranslator()->trans($key, $parameters, 'messages');
    }
}
