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

use CleverAge\ProcessBundle\Exception\MissingProcessException;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Form\ContextValueException;
use CleverAge\UiProcessBundle\Form\ContextValueNormalizer;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\UploadedFileManager;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[Route(
    '/process/launch',
    name: 'cleverage_ui_process_launch',
    requirements: ['process' => '\w+'],
    methods: ['POST', 'GET']
)]
#[IsGranted('ROLE_USER')]
class LaunchAction extends AbstractController
{
    public const CSRF_TOKEN_ID = 'cleverage_ui_process_launch';

    /**
     * The context key of the email of the connected user, added to the context of the processes it launches.
     */
    public const EXECUTION_USER = 'execution_user';

    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly RequestStack $requestStack,
        private readonly ProcessConfigurationsManager $processConfigurationsManager,
        private readonly AdminContextProvider $adminContextProvider,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function __invoke(
        string $uploadDirectory,
    ): Response {
        // Accessed directly, not through the dashboard: the template needs the EasyAdmin context
        $adminContext = $this->adminContextProvider->getContext();
        if (!$adminContext instanceof AdminContextInterface) {
            return $this->redirectToRoute('cleverage_ui_process', ['routeName' => 'cleverage_ui_process_launch'] + ($this->requestStack->getMainRequest()?->query->all() ?? []));
        }
        $processCode = (string) $this->requestStack->getMainRequest()?->query->get('process');
        if ('' === $processCode) {
            throw new MissingProcessException();
        }
        // Only the public processes are listed and can be launched, as with the HTTP API and the scheduler
        if (!\array_key_exists($processCode, $this->processConfigurationsManager->getPublicProcesses())) {
            throw $this->createNotFoundException(\sprintf('Unknown or private process "%s".', $processCode));
        }
        // Before anything of the process is displayed (the default values of its launch form)
        $this->denyAccessUnlessGranted(ProcessVoter::EXECUTE, $processCode, \sprintf('Not granted to execute the process "%s".', $processCode));
        $uiOptions = $this->processConfigurationsManager->getUiOptions($processCode);
        if (null === $uiOptions) {
            throw new \InvalidArgumentException('Missing UI Options');
        }
        if (null === $uiOptions['ui_launch_mode'] || 'modal' === $uiOptions['ui_launch_mode']) {
            // Launched without form: only by a POST request with a CSRF token, sent by the process list (a GET request,
            // e.g. a link or an image on another site followed by a logged-in user, must not launch a process)
            $request = $this->requestStack->getMainRequest();
            if (!$request instanceof Request || !$request->isMethod('POST')) {
                throw new MethodNotAllowedHttpException(['POST'], 'This process is launched by a POST request.');
            }
            if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $this->dispatch($processCode);
            $this->addFlash(
                'success',
                'Process has been added to queue. It will start as soon as possible'
            );

            return $this->redirectToRoute('cleverage_ui_process', ['routeName' => 'cleverage_ui_process_list']);
        }
        $launchForm = $this->processConfigurationsManager->getLaunchFormOptions($processCode) ?? throw MissingProcessException::create($processCode);
        $form = $this->createForm(
            LaunchType::class,
            null,
            [
                'constraints' => $launchForm['constraints'],
                'process_code' => $processCode,
                // Not resolved again by the form type
                'launch_form' => $launchForm,
            ]
        );
        if (false === $form->isSubmitted()) {
            $form->setData($launchForm['data']);
        }
        $form->handleRequest($this->requestStack->getMainRequest());
        // Normalized after the validation: the constraints apply to the typed values
        if ($form->isSubmitted() && $form->isValid() && null !== $values = $this->normalizeValues($form)) {
            [$input, $context] = $values;
            // Only the file written here is deleted once executed, never a file given by its path (text input)
            $deleteInput = false;
            if ($input instanceof UploadedFile) {
                // The extension sent by the browser is reduced: a long one made the writing fail (500)
                $extension = UploadedFileManager::getSafeExtension($input);
                $filename = \sprintf('%s/%s%s', $uploadDirectory, Uuid::v4(), '' === $extension ? '' : '.'.$extension);
                (new Filesystem())->dumpFile($filename, $input->getContent());
                $input = $filename;
                $deleteInput = true;
            }
            /** @var string $processCode */
            $processCode = $form->getConfig()->getOption('process_code');
            $this->dispatch($processCode, $input, $context, $deleteInput);
            $this->addFlash(
                'success',
                'Process has been added to queue. It will start as soon as possible'
            );

            return $this->redirectToRoute('cleverage_ui_process', ['routeName' => 'cleverage_ui_process_list']);
        }
        $adminContext->getAssets()->addJsAsset(Asset::fromEasyAdminAssetPackage('field-collection.js')->getAsDto());

        return $this->render(
            '@CleverAgeUiProcess/admin/process/launch.html.twig',
            [
                'form' => $form->createView(),
            ]
        );
    }

    /**
     * The input (an uploaded file is kept as is) and the context of the submitted form, converted into process values;
     * null when a value cannot be converted, the error being reported on its field.
     *
     * @param FormInterface<array<string, mixed>|null> $form
     *
     * @return array{mixed, array<string, mixed>}|null
     */
    private function normalizeValues(FormInterface $form): ?array
    {
        $normalizer = new ContextValueNormalizer();
        $field = $form->get('input');
        try {
            $input = $field->getData();
            if (!$input instanceof UploadedFile) {
                $input = $normalizer->normalize($input, 'input');
            }
            $contextForm = $form->get('context');
            /** @var array<int|string, mixed> $data */
            $data = $contextForm->getData() ?? [];
            $context = [];
            foreach ($data as $key => $value) {
                $key = (string) $key;
                // A declared field, or the free context pairs
                $field = $contextForm->has($key) ? $contextForm->get($key) : $contextForm;
                $context[$key] = $normalizer->normalize($value, $key);
            }
        } catch (ContextValueException $e) {
            // Translated as the messages of the validation (the message of a FormError is displayed as is)
            $message = $this->translator?->trans($e->messageTemplate, $e->parameters, 'validators') ?? $e->getMessage();
            $field->addError(new FormError($message, $e->messageTemplate, $e->parameters));

            return null;
        }

        return [$input, $context];
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function dispatch(string $processCode, mixed $input = null, array $context = [], bool $deleteInput = false): void
    {
        $message = new ProcessExecuteMessage(
            $processCode,
            $input,
            // Set last: a context value cannot replace the connected user
            [self::EXECUTION_USER => $this->getUser()?->getEmail()] + $context,
            $deleteInput
        );
        $this->messageBus->dispatch($message);
    }

    #[\Override]
    protected function getUser(): ?User
    {
        /** @var User $user */
        $user = parent::getUser();

        return $user;
    }
}
