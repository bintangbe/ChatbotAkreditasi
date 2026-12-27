<?php

namespace Tests\Feature\Chatbot;

use App\Models\ChatLog;
use App\Models\User;
use App\Services\ChatbotService;
use Tests\Concerns\SkemaChatbot;
use Tests\TestCase;

/** Batas input dan jumlah pertanyaan, serta pemisahan riwayat chat antarakun. */
class BatasChatTest extends TestCase
{
    use SkemaChatbot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanSkema();
    }

    private function pengguna(string $nama): User
    {
        return User::factory()->create(['username' => $nama]);
    }

    private function chatbotPalsu(int $kali): void
    {
        $this->mock(ChatbotService::class)->shouldReceive('tanya')->times($kali)->andReturn([
            'reply' => 'ok', 'sources' => [], 'status' => ChatLog::STATUS_SUCCESS, 'durasi_ms' => 1, 'rujukan' => [], 'log' => null,
        ]);
    }

    public function test_input_tidak_valid_ditolak_tanpa_memanggil_llm(): void
    {
        $this->chatbotPalsu(0);
        $this->actingAs($this->pengguna('a'));

        foreach (['', '   ', ['x'], str_repeat('a', 2001)] as $isi) {
            $this->postJson(route('chat.send'), ['chatInput' => $isi])->assertUnprocessable()->assertJsonValidationErrors('chatInput');
        }
    }

    public function test_dua_ribu_karakter_diterima(): void
    {
        $this->chatbotPalsu(1);
        $this->actingAs($this->pengguna('a'))->postJson(route('chat.send'), ['chatInput' => str_repeat('é', 2000)])
            ->assertOk()->assertJson(['reply' => 'ok']);
    }

    public function test_batas_per_menit_berlaku_per_pengguna(): void
    {
        config(['chatbot.batas_chat.per_menit' => 2]);
        $this->chatbotPalsu(3);

        $this->actingAs($this->pengguna('a'));
        $this->postJson(route('chat.send'), ['chatInput' => 'x'])->assertOk();
        $this->postJson(route('chat.send'), ['chatInput' => 'x'])->assertOk();
        $this->assertStringContainsString('satu menit', $this->postJson(route('chat.send'), ['chatInput' => 'x'])->assertTooManyRequests()->json('message'));

        $this->actingAs($this->pengguna('b'))->postJson(route('chat.send'), ['chatInput' => 'x'])->assertOk();
    }

    public function test_batas_harian(): void
    {
        config(['chatbot.batas_chat.per_hari' => 1]);
        $this->chatbotPalsu(1);
        $this->actingAs($this->pengguna('a'))->postJson(route('chat.send'), ['chatInput' => 'x'])->assertOk();
        $this->assertStringContainsString('harian', $this->postJson(route('chat.send'), ['chatInput' => 'x'])->assertTooManyRequests()->json('message'));
    }

    public function test_halaman_hanya_menerima_sesi_milik_sendiri(): void
    {
        $a = $this->pengguna('a');
        $b = $this->pengguna('b');
        foreach ([[$a, 'sess-milik-a'], [$b, 'sess-milik-b']] as [$u, $sesi]) {
            ChatLog::create(['user_id' => $u->id, 'sumber' => ChatLog::SUMBER_CHAT, 'session_id' => "u{$u->id}-{$sesi}",
                'pertanyaan' => 'x', 'status' => ChatLog::STATUS_SUCCESS, 'durasi_ms' => 1]);
        }

        $v = $this->actingAs($a)->withoutVite()->get(route('asisten-ai'))->assertOk();
        $this->assertSame(['sess-milik-a'], $v->viewData('sesiMilikSaya'));
        $v->assertDontSee('sess-milik-b');

        $lama = fn (User $u) => ChatLog::create(['user_id' => $u->id, 'sumber' => ChatLog::SUMBER_CHAT,
            'pertanyaan' => 'x', 'status' => ChatLog::STATUS_SUCCESS, 'durasi_ms' => 1])->id;
        $idA = $lama($a);
        $lama($b);
        $this->assertSame([$idA], $this->get(route('asisten-ai'))->viewData('logMilikSaya'));
    }
}
