<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Family;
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

    private const TOKEN = 'test-token-0123456789abcdef';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mcp.http_token' => self::TOKEN, 'mcp.user_email' => 'dueno@bynad.test']);

        $family = Family::create(['name' => 'Test', 'usd_rate' => 1000]);

        $this->user = User::create([
            'name' => 'Dueno',
            'email' => 'dueno@bynad.test',
            'password' => 'secret',
            'email_verified_at' => now(),
        ]);

        $family->users()->attach($this->user->id, ['role' => 'admin']);
    }

    private function rpc(array $message, ?string $token = self::TOKEN)
    {
        $headers = ['Accept' => 'application/json'];

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->withHeaders($headers)->postJson('/mcp', $message);
    }

    public function test_it_refuses_requests_without_a_token(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], null)
            ->assertStatus(401);
    }

    public function test_it_refuses_a_wrong_token(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], 'otro-token')
            ->assertStatus(401);
    }

    public function test_it_is_switched_off_when_no_token_is_configured(): void
    {
        config(['mcp.http_token' => '']);

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertStatus(503);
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

        // It acts as the configured user, not just any user in the database.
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
        $this->withHeaders(['Authorization' => 'Bearer '.self::TOKEN])
            ->getJson('/mcp')
            ->assertStatus(405);
    }

    public function test_the_endpoint_needs_no_csrf_token_or_session(): void
    {
        // Claude calls from Anthropic's cloud with no cookie jar at all.
        $this->rpc(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'ping'])->assertOk();
    }
}
