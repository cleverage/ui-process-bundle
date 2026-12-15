<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/UiProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\UiProcessBundle\Controller\Admin\Process;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Intl\IntlFormatterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @internal
 */
#[Route('/process/list', name: 'cleverage_ui_process_list')]
#[IsGranted('ROLE_USER')]
class ListAction extends AbstractController
{
    public function __construct(
        private readonly IntlFormatterInterface $intlFormatter,
        private readonly ProcessConfigurationsManager $processConfigurationsManager,
        private readonly AdminContextProvider $adminContextProvider,
    ) {
    }

    public function __invoke(): Response
    {
        // Accessed directly, not through the dashboard: the template needs the EasyAdmin context
        if (!$this->adminContextProvider->getContext() instanceof AdminContextInterface) {
            return $this->redirectToRoute('cleverage_ui_process', ['routeName' => 'cleverage_ui_process_list']);
        }

        return $this->render(
            '@CleverAgeUiProcess/admin/process/list.html.twig',
            [
                // The public processes that the user is granted to view or to execute
                'processes' => array_filter(
                    $this->processConfigurationsManager->getPublicProcesses(),
                    fn (ProcessConfiguration $configuration): bool => $this->isGranted(ProcessVoter::VIEW, $configuration->getCode())
                        || $this->isGranted(ProcessVoter::EXECUTE, $configuration->getCode())
                ),
                'IntlFormatterService' => $this->intlFormatter,
            ]
        );
    }
}
