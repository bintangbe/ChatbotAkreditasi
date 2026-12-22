<?php

/**
 * Ambil system message (node "AI Agent") dan deskripsi tool (node "searchdocuments1")
 * dari ekspor workflow n8n, supaya prompt versi Laravel sama persis dengan versi n8n.
 * Satu-satunya perubahan: salah ketik "Jikaq" menjadi "Jika".
 *
 * Pakai (dari akar repo):
 *   php tools/ambil_prompt.php "docs/arsip-n8n/ChatbotAsisten (8).json"
 */

$sumber = $argv[1] ?? null;
if (!$sumber || !is_file($sumber)) {
    fwrite(STDERR, "Berikan path file JSON workflow n8n.\n");
    exit(1);
}

$workflow = json_decode(file_get_contents($sumber), true, 512, JSON_THROW_ON_ERROR);
$node = [];
foreach ($workflow['nodes'] as $n) {
    $node[$n['name']] = $n['parameters'];
}

$prompt    = $node['AI Agent']['options']['systemMessage'] ?? null;
$deskripsi = $node['searchdocuments1']['toolDescription'] ?? null;

if (!is_string($prompt) || !is_string($deskripsi)) {
    fwrite(STDERR, "Node 'AI Agent' atau 'searchdocuments1' tidak ditemukan.\n");
    exit(1);
}

$panjangAsli = mb_strlen($prompt);
if (substr_count($prompt, 'Jikaq') !== 1) {
    fwrite(STDERR, "Salah ketik 'Jikaq' tidak ditemukan tepat satu kali; prompt sudah berubah?\n");
    exit(1);
}
$prompt = str_replace('Jikaq', 'Jika', $prompt);

$folder = __DIR__ . '/../resources/prompts';
if (!is_dir($folder)) {
    mkdir($folder, 0775, true);
}

// Ditulis apa adanya, tanpa baris baru tambahan, supaya panjangnya bisa dites
file_put_contents($folder . '/akreditasi.md', $prompt);
file_put_contents($folder . '/deskripsi_tool.md', $deskripsi);

echo "System message : {$panjangAsli} -> " . mb_strlen($prompt) . " karakter\n";
echo 'Deskripsi tool : ' . mb_strlen($deskripsi) . " karakter\n";
