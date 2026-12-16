<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Services\VacationFund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackerMcpHttpTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.mcp_access_token' => $this->token, 'app.mcp_allowed_origins' => 'https://chatgpt.com']);
    }

    private function callMcp(string $method, array $params = [], int $id = 1)
    {
        return $this->withHeaders([
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2025-11-25',
        ])->postJson('/mcp/'.$this->token, ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);
    }

    public function test_http_initialize_list_and_read_tool(): void
    {
        Category::create(['name' => 'Alimentari', 'type' => 'expense']);

        $init = $this->callMcp('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
        $init->assertOk()->assertJsonPath('result.protocolVersion', '2025-11-25');
        $this->assertStringContainsString('no-store', $init->headers->get('Cache-Control'));

        $list = $this->callMcp('tools/list');
        $list->assertOk()->assertJsonCount(17, 'result.tools');
        $tools = json_decode($list->getContent())->result->tools;
        foreach ($tools as $tool) {
            $this->assertSame('object', $tool->inputSchema->type);
            $this->assertIsObject($tool->inputSchema->properties);
        }

        $call = $this->callMcp('tools/call', ['name' => 'list_categories', 'arguments' => []]);
        $call->assertOk()->assertJsonPath('result.structuredContent.categories.0.name', 'Alimentari');
    }

    public function test_secret_and_origin_are_checked_before_tool_access(): void
    {
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $this->postJson('/mcp/'.str_repeat('a', 64), $body)->assertNotFound();

        config(['app.mcp_access_token' => '']);
        $this->postJson('/mcp/'.$this->token, $body)->assertNotFound();
        config(['app.mcp_access_token' => $this->token]);

        $this->withHeaders(['Origin' => 'https://evil.example'])->postJson('/mcp/'.$this->token, $body)->assertForbidden();
        $this->withHeaders(['Origin' => 'https://chatgpt.com'])->postJson('/mcp/'.$this->token, $body)->assertOk();
        $this->withHeaders(['Origin' => 'https://claude.ai'])->postJson('/mcp/'.$this->token, $body)->assertOk();
    }

    public function test_notifications_and_get_follow_streamable_http_contract(): void
    {
        $this->withHeaders(['Accept' => 'text/event-stream'])->get('/mcp/'.$this->token)->assertStatus(405);
        $this->postJson('/mcp/'.$this->token, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->withHeaders(['MCP-Protocol-Version' => 'invalid'])->postJson('/mcp/'.$this->token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertBadRequest();
    }

    public function test_supported_protocol_versions_negotiate_with_claude_origin(): void
    {
        foreach (['2025-03-26', '2025-06-18', '2025-11-25'] as $version) {
            $this->withHeaders([
                'Origin' => 'https://claude.ai',
                'Accept' => 'application/json, text/event-stream',
                'MCP-Protocol-Version' => $version,
            ])->postJson('/mcp/'.$this->token, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => $version,
                    'capabilities' => [],
                    'clientInfo' => ['name' => 'Anthropic', 'version' => '1.0.0'],
                ],
            ])->assertOk()->assertJsonPath('result.protocolVersion', $version);
        }
    }

    public function test_vacation_fund_tracks_internal_transfers_and_reclassifies_only_the_selected_expense(): void
    {
        $category = Category::create(['name' => 'Vacanze', 'type' => 'expense']);
        $date = now('Europe/Rome')->toDateString();
        $oldDeposit = Transaction::create([
            'category_id' => $category->id, 'type' => 'expense', 'amount' => 80,
            'date' => $date, 'description' => 'Accantonamento storico',
        ]);
        Transaction::create([
            'category_id' => $category->id, 'type' => 'expense', 'amount' => 25,
            'date' => $date, 'description' => 'Biglietto pagato',
        ]);

        $this->get(route('vacation-fund.index'))->assertRedirect(route('pin.show'));
        $this->withSession(['pin_verified' => true])->post(route('vacation-fund.store'), [
            'direction' => 'deposit', 'amount' => '50.50', 'date' => $date,
        ])->assertRedirect(route('vacation-fund.index'));
        $this->get(route('vacation-fund.index'))->assertOk()->assertSee('50,50 €');

        $invoke = fn (string $name, array $arguments = []) => $this->callMcp('tools/call', compact('name', 'arguments'));
        $invoke('list_transactions')->assertJsonPath('result.structuredContent.total_expense', 105);
        $invoke('record_vacation_fund_movement', ['direction' => 'release', 'amount' => 60, 'date' => $date])
            ->assertJsonPath('result.isError', true);
        $args = ['transaction_id' => $oldDeposit->id];
        $invoke('reclassify_expense_as_vacation_saving', $args + ['confirm' => false])->assertJsonPath('result.isError', true);
        $invoke('reclassify_expense_as_vacation_saving', $args + ['confirm' => true])
            ->assertJsonPath('result.structuredContent.movement.source_transaction_id', $oldDeposit->id);
        $invoke('reclassify_expense_as_vacation_saving', $args + ['confirm' => true])->assertJsonPath('result.isError', true);

        $invoke('record_vacation_fund_movement', ['direction' => 'release', 'amount' => 25.25, 'date' => $date])
            ->assertJsonPath('result.structuredContent.movement.direction', 'release');
        $invoke('get_vacation_fund', ['limit' => 2])
            ->assertJsonPath('result.structuredContent.balance', 105.25)
            ->assertJsonPath('result.structuredContent.next_offset', 2)
            ->assertJsonCount(2, 'result.structuredContent.movements');
        $invoke('list_transactions')
            ->assertJsonPath('result.structuredContent.total_expense', 25)
            ->assertJsonCount(1, 'result.structuredContent.transactions');
    }

    public function test_deposit_can_be_edited_and_deleted_without_overdrawing_the_fund(): void
    {
        $date = now('Europe/Rome')->toDateString();
        $fund = app(VacationFund::class);
        $deposit = $fund->record(['direction' => 'deposit', 'amount' => 100, 'date' => $date, 'notes' => 'Nota']);
        $release = $fund->record(['direction' => 'release', 'amount' => 40, 'date' => $date]);
        $editUrl = route('vacation-fund.edit', $deposit);
        $this->withSession(['pin_verified' => true])->get($editUrl)->assertOk()->assertSee('100.00');
        $this->patch(route('vacation-fund.update', $deposit), ['amount' => '30.00'])->assertSessionHasErrors('amount');
        $this->patch(route('vacation-fund.update', $deposit), ['amount' => '75.25'])
            ->assertRedirect(route('vacation-fund.index'));
        $this->assertSame(3525, $fund->balanceCents());

        $invoke = fn (string $name, array $arguments) => $this->callMcp('tools/call', compact('name', 'arguments'));
        $invoke('update_vacation_fund_deposit', ['id' => $deposit->id, 'description' => 'Hotel'])
            ->assertJsonPath('result.structuredContent.movement.description', 'Hotel')
            ->assertJsonPath('result.structuredContent.movement.notes', 'Nota');
        $invoke('update_vacation_fund_deposit', ['id' => $release->id, 'amount' => 1])->assertJsonPath('result.isError', true);

        $delete = fn (bool $confirm) => $invoke('delete_vacation_fund_deposit', ['id' => $deposit->id, 'confirm_delete' => $confirm]);
        $delete(true)->assertJsonPath('result.isError', true);
        $this->assertSame(3525, $fund->balanceCents());

        $fund->record(['direction' => 'deposit', 'amount' => 60, 'date' => $date]);
        $delete(false)->assertJsonPath('result.isError', true);
        $delete(true)->assertJsonPath('result.structuredContent.deleted_movement.id', $deposit->id);
        $this->assertDatabaseMissing('vacation_fund_movements', ['id' => $deposit->id]);
        $this->assertSame(2000, $fund->balanceCents());
    }

    public function test_write_tool_persists_a_transaction(): void
    {
        $category = Category::create(['name' => 'Trasporti', 'type' => 'expense']);
        $response = $this->callMcp('tools/call', [
            'name' => 'create_transaction',
            'arguments' => [
                'type' => 'expense', 'amount' => 12.75,
                'category_id' => $category->id, 'date' => '2026-10-25',
                'description' => 'Biglietto treno',
            ],
        ]);

        $response->assertOk()->assertJsonPath('result.structuredContent.transaction.amount', 12.75);
        $this->assertDatabaseHas('transactions', ['description' => 'Biglietto treno', 'amount' => 12.75]);
    }
}
