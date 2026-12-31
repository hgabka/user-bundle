<?php

namespace Hgabka\UserBundle\Command;

use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:backend-user:disable-2fa', description: 'Removes the second factor of a user, e.g. after a lost phone')]
class DisableTwoFactorCommand extends Command
{
    public function __construct(private readonly UserManagerInterface $userManager, private readonly TwoFactorManager $twoFactorManager)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED, 'The username');
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $username = (string) $input->getArgument('username');
        $user = $this->userManager->findUserBy(['username' => $username]);

        if (!$user instanceof TwoFactorUserInterface) {
            $io->error(sprintf(null === $user ? 'There is no user "%s".' : 'The user "%s" cannot have a second factor.', $username));

            return Command::FAILURE;
        }

        $this->twoFactorManager->disable($user, true);
        $io->success(sprintf('The second factor of "%s" has been removed.', $username));

        return Command::SUCCESS;
    }
}
