<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Family;
use App\Models\McpToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The remote MCP endpoint is reachable from the internet, so its guard matters
 * as much as its protocol.
 */
class McpEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $partner;

    private string $token;

    private string $partnerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $family = Family::create(['name' => 'Test', 'usd_rate' => 1000]);

        $this->user = User::create([
            'name' => 'Dueno',
            'email' => 'dueno@bynad.test',
            'password' => 'secret',
            'email_verified_at' => now(),
        ]);

        $this->partner = User::create([
            'name' => 'Karen',
            'email' => 'karen@bynad.test',
            'password' => 'secret',
            'email_verified_at' => now(),
        ]);

        $family->users()->attach($this->user->id, ['role' => 'admin']);
        $family->users()->attach($this->partner->id, ['role' => 'member']);

        [, $this->token] = McpToken::issueFor($this->user, 'test');
        [, $this->partnerToken] = McpToken::issueFor($this->partner, 'test');
    }

    private function rpc(array $message, ?string $token = null)
    {
        $token ??= $this->token;

        $headers = ['Accept' => 'application/json'];

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->withHeaders($headers)->postJson('/mcp', $message);
    }

    public function test_it_refuses_requests_without_a_token(): void
    {
        $this->withHeaders(['Accept' => 'application/json'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(401);
    }

    public function test_it_refuses_a_wrong_token(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], 'otro-token')
            ->assertStatus(401);
    }

    public function test_it_is_switched_off_when_no_token_has_been_issued(): void
    {
        McpToken::query()->delete();

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(503);
    }

    public function test_a_revoked_token_stops_working(): void
    {
        [$record, $token] = McpToken::issueFor($this->user, 'temporal');

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], $token)->assertOk();

        $record->delete();

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], $token)->assertStatus(401);
    }

    public function test_each_token_acts_as_its_own_owner(): void
    {
        $mine = $this->rpc([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'family_members', 'arguments' => []],
        ])->assertOk();

        $hers = $this->rpc([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'family_members', 'arguments' => []],
        ], $this->partnerToken)->assertOk();

        $actingAs = fn ($response) => json_decode(
            $response->json('result.content.0.text'), true
        )['acting_as']['id'];

        $this->assertSame($this->user->id, $actingAs($mine));
        $this->assertSame($this->partner->id, $actingAs($hers));
    }

    public function test_what_karen_loads_is_recorded_under_her_name(): void
    {
        $this->rpc([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => [
                'name' => 'variable_expense_create',
                'arguments' => ['description' => 'Farmacia', 'amount' => 9_000],
            ],
        ], $this->partnerToken)->assertOk();

        $expense = \App\Models\VariableExpense::firstOrFail();

        $this->assertSame($this->partner->id, $expense->user_id, 'El gasto quedo a nombre de otra persona');
    }

    public function test_the_token_records_when_it_was_last_used(): void
    {
        $record = McpToken::where('user_id', $this->user->id)->firstOrFail();
        $this->assertNull($record->last_used_at);

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();

        $this->assertNotNull($record->fresh()->last_used_at);
    }

    public function test_it_completes_the_mcp_handshake(): void
    {
        $response = $this->rpc([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 't', 'version' => '1']],
        ]);

        $response->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'bynad-finance');

        // It acts as the token's owner, not as whoever happens to be first.
        $this->assertStringContainsString('dueno@bynad.test', $response->json('result.instructions'));
    }

    public function test_it_lists_the_tools(): void
    {
        $tools = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk()
            ->json('result.tools');

        $this->assertGreaterThan(50, count($tools));
        $this->assertContains('finance_context', array_column($tools, 'name'));
    }

    public function test_it_runs_a_tool_and_writes_to_the_database(): void
    {
        $response = $this->rpc([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'account_create',
                'arguments' => ['name' => 'Galicia', 'type' => 'banco', 'currency' => 'ARS', 'balance' => 50_000],
            ],
        ])->assertOk();

        $this->assertNull($response->json('result.isError'));

        $account = Account::where('name', 'Galicia')->firstOrFail();
        $this->assertSame(50_000.0, (float) $account->balance);
        $this->assertSame($this->user->id, $account->user_id);
    }

    public function test_a_tool_error_comes_back_as_a_tool_error_not_a_crash(): void
    {
        $response = $this->rpc([
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => ['name' => 'account_update', 'arguments' => ['id' => 99999, 'name' => 'x']],
        ])->assertOk();

        $this->assertTrue($response->json('result.isError'));
    }

    public function test_a_notification_is_acknowledged_with_no_body(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertStatus(202)
            ->assertNoContent(202);
    }

    public function test_get_is_not_a_transport(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->getJson('/mcp')
            ->assertStatus(405);
    }

    public function test_the_endpoint_needs_no_csrf_token_or_session(): void
    {
        // Claude calls from Anthropic's cloud with no cookie jar at all.
        $this->rpc(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'ping'])->assertOk();
    }
}
