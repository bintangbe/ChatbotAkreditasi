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

    /**
     * Sidik jari SHA-256 dari systemMessage node "AI Agent" di workflow n8n
     * "ChatbotAsisten (8).json" (setelah "Jikaq" diganti "Jika"). File JSON-nya
     * sudah dihapus dari repo; salinannya masih ada di riwayat git.
     */
    public function test_sama_dengan_json_n8n_kecuali_salah_ketik(): void
    {
        $this->assertSame(
            '9f7549cb9cf617984ae27176b9b228c0d7201f42fc03dddfeb4293d4ffb7c0ce',
            hash('sha256', $this->prompt())
        );
    }
}
