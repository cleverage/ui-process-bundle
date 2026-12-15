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

namespace CleverAge\UiProcessBundle\Tests\Functional;

use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\Form\ContextValueNormalizer;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\ContextFormType;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;
use CleverAge\UiProcessBundle\Form\Type\ProcessContextType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionAuthenticator;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use CleverAge\UiProcessBundle\Validator\CronExpressionValidator;
use CleverAge\UiProcessBundle\Validator\EveryExpressionValidator;
use CleverAge\UiProcessBundle\Validator\IsValidProcessCodeValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ProcessScheduleCrudController::class)]
#[UsesClass(EnumField::class)]
#[UsesClass(ProcessDashboardController::class)]
#[UsesClass(ProcessScheduleType::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(User::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessScheduleRepository::class)]
#[UsesClass(HttpProcessExecutionAuthenticator::class)]
#[UsesClass(LogLevelExtension::class)]
#[UsesClass(MD5Extension::class)]
#[UsesClass(ProcessExecutionExtension::class)]
#[UsesClass(ProcessExtension::class)]
#[UsesClass(CronExpressionValidator::class)]
#[UsesClass(EveryExpressionValidator::class)]
#[UsesClass(IsValidProcessCodeValidator::class)]
#[UsesClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(LaunchType::class)]
#[UsesClass(ContextFormType::class)]
#[UsesClass(ContextValueNormalizer::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(LogRecordCrudController::class)]
#[UsesClass(ProcessExecutionCrudController::class)]
#[UsesClass(UserCrudController::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessExecutionRepository::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
#[UsesClass(ContextField::class)]
#[UsesClass(ProcessVoter::class)]
class ProcessScheduleCrudTest extends FunctionalTestCase
{
    public function testIndexWarnsWhenNoWorkerIsRunning(): void
    {
        $this->login();
        $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $this->createSchedule(ProcessScheduleType::EVERY, '10 seconds');

        $crawler = $this->client->request('GET', '/process/process-schedule');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('table tbody tr'));
        // No "messenger:consume scheduler_cron" process in the test environment
        self::assertSelectorTextContains('.alert-warning', 'bin/console messenger:consume scheduler_cron');
        // The next execution is only computed for CRON expressions
        self::assertMatchesRegularExpression('/\d{4}-\d{2}-\d{2}T04:00:00/', $crawler->filter('table')->text());
    }

    public function testCreate(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        self::assertResponseIsSuccessful();
        // Only the public processes can be scheduled
        $options = $crawler->filter('select[name="ProcessSchedule[process]"] option')->each(static fn ($option): string => (string) $option->attr('value'));
        self::assertContains('test.process', $options);
        self::assertNotContains('test.private', $options);

        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.process';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $values['ProcessSchedule']['input'] = 'my input';
        $values['ProcessSchedule']['context'] = ['extra' => [['key' => 'key1', 'value' => 'value1']]];
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseRedirects();
        $schedules = $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll();
        self::assertCount(1, $schedules);
        self::assertSame('test.process', $schedules[0]->getProcess());
        self::assertSame(ProcessScheduleType::CRON, $schedules[0]->getType());
        self::assertSame('*/5 * * * *', $schedules[0]->getExpression());
        self::assertSame('my input', $schedules[0]->getInput());
        self::assertTrue($schedules[0]->isEnabled());
    }

    public function testInvalidExpressionIsRejected(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.process';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = 'not a cron expression';
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll());
    }

    public function testEdit(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::EVERY, '10 seconds');

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Save changes')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['expression'] = '1 hour';
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        self::assertSame('1 hour', $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->getExpression());
    }

    public function testDisable(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Save changes')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        self::assertSame('1', $values['ProcessSchedule']['enabled']);
        unset($values['ProcessSchedule']['enabled']);
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        self::assertFalse($this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->isEnabled());

        // No next execution for a disabled schedule
        $crawler = $this->client->request('GET', '/process/process-schedule');
        self::assertResponseIsSuccessful();
        self::assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}T04:00:00/', $crawler->filter('table')->text());
    }

    public function testProcessSelectReloadsTheContextWithHtmx(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new');

        $select = $crawler->filter('select[name="ProcessSchedule[process]"]');
        self::assertSame('change', $select->attr('hx-trigger'));
        self::assertSame('#context-tab-content', $select->attr('hx-target'));
        self::assertSame('#context-tab-content', $select->attr('hx-select'));
        self::assertSame('outerHTML', $select->attr('hx-swap'));
        self::assertStringStartsWith('/process/process-schedule/new', (string) $select->attr('hx-get'));
        self::assertCount(1, $crawler->filter('#context-tab-content'));
        // Served from the "public" directory of the bundle (assets:install)
        // (versioned by AssetMapper when the application uses it)
        self::assertCount(1, $crawler->filter('script[src*="bundles/cleverageuiprocess/js/htmx.min"]'));
        self::assertCount(1, $crawler->filter('script[src*="bundles/cleverageuiprocess/js/context-form"]'));
    }

    public function testContextFieldsOfTheRequestedProcess(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_strict', server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        // The field declared by the launch form, with its default value, and no free key/value pairs
        self::assertSame(',', $crawler->filter('#context-tab-content input[name="ProcessSchedule[context][delimiter]"]')->attr('value'));
        self::assertCount(0, $crawler->filter('#context-tab-content [data-num-items], #context-tab-content .field-collection-add-button'));
    }

    public function testContextWithoutLaunchFormIsFreeKeyValue(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.process', server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="ProcessSchedule[context][delimiter]"]'));
        self::assertCount(1, $crawler->filter('#context-tab-content .field-collection-add-button'));
    }

    public function testCreateWithTheContextOfTheLaunchForm(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_strict', server: ['HTTP_HX_REQUEST' => 'true']);
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.form_strict';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $values['ProcessSchedule']['context'] = ['delimiter' => ';'];
        $this->client->request($form->getMethod(), '/process/process-schedule/new', $values);

        self::assertResponseRedirects();
        $schedules = $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll();
        self::assertCount(1, $schedules);
        // The stored format is a list of key/value rows
        self::assertSame([['key' => 'delimiter', 'value' => ';']], $schedules[0]->getContext());
    }

    public function testContextFieldConstraintsApply(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.form_custom_constraint';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $values['ProcessSchedule']['context'] = ['count' => '3'];
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll());
    }

    public function testEditDisplaysTheStoredContext(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_strict');
        $schedule->setContext([['key' => 'delimiter', 'value' => '|']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSame('|', $crawler->filter('input[name="ProcessSchedule[context][delimiter]"]')->attr('value'));
    }

    public function testEditDisplaysAStoredDate(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_date');
        $schedule->setContext([['key' => 'day', 'value' => '2026-11-27T00:00:00+00:00']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSame('2026-11-27', $crawler->filter('input[name="ProcessSchedule[context][day]"]')->attr('value'));
        self::assertSelectorNotExists('.alert-warning');
    }

    public function testEditWithAStoredValueUnreadableByItsFieldDoesNotFail(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_date');
        $schedule->setContext([['key' => 'day', 'value' => 'not a date']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertEmpty($crawler->filter('input[name="ProcessSchedule[context][day]"]')->attr('value'));
        self::assertSelectorTextContains('.alert-warning', 'The context keys "day" of this schedule cannot be displayed');
    }

    public function testEditWarnsAboutTheStoredContextThatTheLaunchFormDoesNotAccept(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_strict');
        $schedule->setContext([['key' => 'delimiter', 'value' => ';'], ['key' => 'legacy', 'value' => '1']]);
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'The context keys "legacy" of this schedule cannot be displayed');
    }

    public function testNewWithAScalarProcessScheduleQueryParameterDoesNotFail(): void
    {
        $this->login();

        $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule=1', server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
    }

    public function testRequestedProcessDefaultsDoNotChangeTheStoredContext(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.process');
        $schedule->setContext([['key' => 'key1', 'value' => 'value1']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit?ProcessSchedule[process]=test.form_strict', server: ['HTTP_HX_REQUEST' => 'true']);

        // The default values of the requested process are displayed, the managed schedule keeps its context
        self::assertSame(',', $crawler->filter('input[name="ProcessSchedule[context][delimiter]"]')->attr('value'));
        self::assertSame([['key' => 'key1', 'value' => 'value1']], $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->getContext());
    }

    public function testEditKeepsTheFreeKeyValuePairs(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setContext([['key' => 'key1', 'value' => 'value1']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');
        $form = $crawler->selectButton('Save changes')->form();
        $this->client->request($form->getMethod(), $form->getUri(), $form->getPhpValues());

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        self::assertSame([['key' => 'key1', 'value' => 'value1']], $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->getContext());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideEnumFields(): iterable
    {
        yield 'backed enum (stored by value)' => ['test.form_enum_default', 'delimiter', ','];
        yield 'pure enum (stored by name)' => ['test.form_enum', 'choice', 'Foo'];
    }

    #[DataProvider('provideEnumFields')]
    public function testCreateThenEditWithAnEnumField(string $process, string $key, string $stored): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]='.$process, server: ['HTTP_HX_REQUEST' => 'true']);
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = $process;
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        // The view value of the case: its value for a backed enum, its index for a pure enum
        $option = (string) $crawler->filter('select[name="ProcessSchedule[context]['.$key.']"] option:not([value=""])')->attr('value');
        $values['ProcessSchedule']['context'] = [$key => $option];
        $this->client->request($form->getMethod(), '/process/process-schedule/new', $values);

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        $schedule = $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll()[0];
        self::assertSame([['key' => $key, 'value' => $stored]], $schedule->getContext());

        // The stored value is selected again, and kept when the schedule is saved again
        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');
        self::assertResponseIsSuccessful();
        self::assertSame($option, $crawler->filter('select[name="ProcessSchedule[context]['.$key.']"] option[selected]')->attr('value'));
        $form = $crawler->selectButton('Save changes')->form();
        $this->client->request($form->getMethod(), $form->getUri(), $form->getPhpValues());

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        self::assertSame([['key' => $key, 'value' => $stored]], $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->getContext());
    }

    public function testGlobalConstraintsOfTheLaunchFormApply(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_global_constraints', server: ['HTTP_HX_REQUEST' => 'true']);
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.form_global_constraints';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $values['ProcessSchedule']['context'] = ['code' => ''];
        $crawler = $this->client->request($form->getMethod(), '/process/process-schedule/new', $values);

        // "form.constraints": the "code" key must not be blank
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('This value should not be blank.', $crawler->filter('#context-tab-content')->text());
        self::assertSame([], $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll());

        $values['ProcessSchedule']['context'] = ['code' => 'A1'];
        $this->client->request($form->getMethod(), '/process/process-schedule/new', $values);

        self::assertResponseRedirects();
        self::assertCount(1, $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll());
    }

    public function testStoredExecutionUserIsRemovedOnSave(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setContext([['key' => 'execution_user', 'value' => 'admin@example.com'], ['key' => 'key1', 'value' => 'value1']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'The context keys "execution_user" of this schedule cannot be displayed');
        // An existing schedule holding the reserved key can still be saved, without it
        $form = $crawler->selectButton('Save changes')->form();
        $this->client->request($form->getMethod(), $form->getUri(), $form->getPhpValues());

        self::assertResponseRedirects();
        $this->getEntityManager()->clear();
        self::assertSame([['key' => 'key1', 'value' => 'value1']], $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId())?->getContext());
    }

    /**
     * Without the scripts, the context of the former process is submitted with the new process: an error, and the
     * context of the new process is displayed.
     */
    public function testProcessChangedWithoutTheScripts(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_strict', server: ['HTTP_HX_REQUEST' => 'true']);
        $form = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $form->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.form_global_constraints';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $values['ProcessSchedule']['context'] = ['delimiter' => ';'];
        $crawler = $this->client->request($form->getMethod(), '/process/process-schedule/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('This form should not contain extra fields.', $crawler->filter('#context-tab-content')->text());
        self::assertCount(1, $crawler->filter('input[name="ProcessSchedule[context][code]"]'));
        self::assertCount(0, $crawler->filter('[name="ProcessSchedule[context][delimiter]"]'));
    }

    /**
     * An option that the form type of a field does not accept is only detected when the form is built.
     */
    public function testFieldOptionRefusedByItsTypeFallsBackToFreePairs(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_bad_field_option');
        $schedule->setContext([['key' => 'code', 'value' => 'a']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'The launch form of the process "test.form_bad_field_option" is invalid');
        self::assertCount(1, $crawler->filter('#context-tab-content .field-collection-add-button'));

        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_bad_field_option', server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        // Displayed in the reloaded row
        self::assertStringContainsString('is invalid, its context is entered as free key/value pairs', $crawler->filter('#context-tab-content')->text());
    }

    public function testStoredValueThatIsNoLongerAChoiceIsNamedInTheWarning(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_fields');
        $schedule->setContext([['key' => 'delimiter', 'value' => 'tab']]);
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'The context keys "delimiter" of this schedule cannot be displayed');
    }

    public function testUndisplayedKeysAreEscapedInTheWarning(): void
    {
        $this->login();
        $schedule = $this->createSchedule(ProcessScheduleType::CRON, '0 4 * * *');
        $schedule->setProcess('test.form_strict');
        $schedule->setContext([['key' => '<img src=x onerror=alert(1)>', 'value' => '1']]);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.alert-warning img'));
        self::assertSelectorTextContains('.alert-warning', 'The context keys "<img src=x onerror=alert(1)>" of this schedule');
    }

    public function testPrivateProcessIsNotDisplayedByHtmx(): void
    {
        $this->login();

        $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.private_form', server: ['HTTP_HX_REQUEST' => 'true']);

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('private-default', $content);
        self::assertStringNotContainsString('ProcessSchedule[context][secret]', $content);
    }

    public function testEntityFqcn(): void
    {
        self::assertSame(ProcessSchedule::class, ProcessScheduleCrudController::getEntityFqcn());
    }

    private function createSchedule(ProcessScheduleType $type, string $expression): ProcessSchedule
    {
        $schedule = new ProcessSchedule();
        $schedule->setProcess('test.process');
        $schedule->setType($type);
        $schedule->setExpression($expression);
        $this->getEntityManager()->persist($schedule);
        $this->getEntityManager()->flush();

        return $schedule;
    }
}
