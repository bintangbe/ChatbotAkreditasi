<?php

namespace Tests\Unit\Chatbot;

use PHPUnit\Framework\TestCase;

/** System message harus sama persis dengan versi n8n, kecuali salah ketik "Jikaq". */
class PromptTest extends TestCase
{
    private function prompt(): string
    {
        return str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../../../resources/prompts/akreditasi.md'));
    }

    public function test_panjang_system_message_15351_karakter(): void
    {
        $this->assertSame(15351, mb_strlen($this->prompt()));
    }

    public function test_salah_ketik_sudah_diperbaiki(): void
    {
        $this->assertStringNotContainsString('Jikaq', $this->prompt());
        $this->assertStringContainsString("4. Jika dokumen hanya memuat sebagian informasi", $this->prompt());
    }

    public function test_sama_dengan_json_n8n_kecuali_salah_ketik(): void
    {
        $json = json_decode(file_get_contents(__DIR__ . '/../../../docs/arsip-n8n/ChatbotAsisten (8).json'), true);
        $asli = collect($json['nodes'])->firstWhere('name', 'AI Agent')['parameters']['options']['systemMessage'];

        $this->assertSame(str_replace('Jikaq', 'Jika', $asli), $this->prompt());
    }
}
