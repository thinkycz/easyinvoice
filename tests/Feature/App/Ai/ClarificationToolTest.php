<?php

declare(strict_types=1);

namespace Tests\Feature\App\Ai;

use App\Ai\Agents\ChatAgent;
use App\Ai\Tools\AskClarifyingQuestionsTool;
use App\Ai\Tools\InvoiceLookupTool;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Laravel\Ai\Tools\Request;

\test('clarifying questions tool returns correct structure', function (): void {
    $tool = new AskClarifyingQuestionsTool();
    $response = $tool->handle(new Request([
        'question' => 'Which store?',
        'options' => ['Prague', 'Brno'],
        'recommended_option' => 'Prague',
    ]));

    $decoded = \json_decode($response, true);

    static::assertSame('Which store?', $decoded['question']);
    static::assertSame(['Prague', 'Brno'], $decoded['options']);
    static::assertSame('Prague', $decoded['recommended_option']);
});

\test('workspace tool is opt-in and limited to the active membership', function (): void {
    $user = UserFactory::new()->createOne();
    $company = CompanyFactory::new()->createOne();
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    ClientFactory::new()->createOne(['company_id' => $company->getKey(), 'name' => 'Example one']);
    ClientFactory::new()->createOne(['name' => 'Example other']);
    $this->be($user, 'users');
    \expect((new ChatAgent())->tools())->toHaveCount(1)->and((new ChatAgent([], true))->tools())->toHaveCount(2);
    $response = (new InvoiceLookupTool())->handle(new Request(['type' => 'clients', 'search' => 'Example']));
    \expect($response)->toContain('Example one')->not->toContain('Example other');
});
