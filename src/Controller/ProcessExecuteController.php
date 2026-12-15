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

namespace CleverAge\UiProcessBundle\Controller;

use CleverAge\ProcessBundle\Manager\ProcessManagerInterface;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Http\Model\HttpProcessExecution;
use CleverAge\UiProcessBundle\Http\ValueResolver\HttpProcessExecuteValueResolver;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Manager\UploadedFileManager;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @internal
 */
#[IsGranted('ROLE_USER')]
#[Route(path: '/http/process/execute', name: 'cleverage_ui_process_http_execute', methods: ['POST'])]
class ProcessExecuteController extends AbstractController
{
    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly MessageBusInterface $bus,
        private readonly ProcessManagerInterface $processManager,
        private readonly ProcessExecutionManager $processExecutionManager,
        private readonly ?UploadedFileManager $uploadedFileManager = null,
    ) {
    }

    public function __invoke(
        #[ValueResolver('http_process_execution')] HttpProcessExecution $httpProcessExecution,
        Request $request,
    ): JsonResponse {
        // Only the file written by the value resolver is deleted, never a file given by its path
        $uploadedInput = $request->attributes->get(HttpProcessExecuteValueResolver::UPLOADED_INPUT_ATTRIBUTE);
        $deleteInput = \is_string($uploadedInput) && $uploadedInput === $httpProcessExecution->input;
        $violations = $this->validator->validate($httpProcessExecution);
        if ($violations->count() > 0) {
            $violationsMessages = [];
            foreach ($violations as $violation) {
                $violationsMessages[] = $violation->getMessage();
            }
            $this->uploadedFileManager?->deleteInput($uploadedInput);
            throw new UnprocessableEntityHttpException(implode('. ', $violationsMessages));
        }
        // After the validation: the code is a public process. The file written by the value resolver is not kept.
        if (!$this->isGranted(ProcessVoter::EXECUTE, $httpProcessExecution->code)) {
            $this->uploadedFileManager?->deleteInput($uploadedInput);
            throw $this->createAccessDeniedException(\sprintf('Not granted to execute the process "%s".', $httpProcessExecution->code));
        }
        /** @var array<string, mixed> $context */
        $context = \is_string($httpProcessExecution->context)
            ? json_decode($httpProcessExecution->context, true)
            : $httpProcessExecution->context;
        if ($httpProcessExecution->queue) {
            $this->bus->dispatch(
                new ProcessExecuteMessage(
                    $httpProcessExecution->code ?? '',
                    $httpProcessExecution->input,
                    $context,
                    $deleteInput
                )
            );

            return new JsonResponse('Process has been added to queue. It will start as soon as possible.');
        }
        $previousProcessExecution = $this->processExecutionManager->getLastProcessExecution();
        try {
            $this->processManager->execute(
                $httpProcessExecution->code ?? '',
                $httpProcessExecution->input,
                $context
            );
        } catch (\Throwable $e) {
            // The id of the process execution allows to find its logs in the UI
            $processExecution = $this->processExecutionManager->getLastProcessExecution();
            $message = $processExecution instanceof ProcessExecution && $processExecution !== $previousProcessExecution
                ? \sprintf('%s (process execution: %s)', rtrim($e->getMessage()), $processExecution->getId())
                : $e->getMessage();

            return new JsonResponse($message, Response::HTTP_INTERNAL_SERVER_ERROR);
        } finally {
            if ($deleteInput) {
                $this->uploadedFileManager?->deleteInput($httpProcessExecution->input);
            }
        }

        return new JsonResponse('Process has been proceed well.');
    }
}
