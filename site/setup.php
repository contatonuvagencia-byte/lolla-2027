<?php
/* Configuração inicial: roda uma vez só. Decifra a semente com a chave de setup, cria as tabelas e define a senha do site. */
declare(strict_types=1);
$DIR = __DIR__ . '/privado';
$CFG = $DIR . '/config.php';
$msg = '';
$feito = is_file($CFG);

function decifra(string $arquivo, string $chave): ?array {
  $e = json_decode((string)@file_get_contents($arquivo), true);
  if (!$e) return null;
  $k = hash_pbkdf2('sha256', strtolower(preg_replace('/\s+/', '', $chave)), base64_decode($e['salt']), 200000, 32, true);
  $txt = openssl_decrypt(base64_decode($e['ct']), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, base64_decode($e['iv']), base64_decode($e['tag']));
  return $txt === false ? null : json_decode($txt, true);
}

if (!$feito && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $s = decifra($DIR . '/semente.enc', (string)($_POST['chave'] ?? ''));
  $senha = (string)($_POST['senha'] ?? '');
  if (!$s) { sleep(2); $msg = 'Chave de configuração errada.'; }
  elseif (strlen($senha) < 6) $msg = 'A senha precisa ter pelo menos 6 caracteres.';
  elseif ($senha !== (string)($_POST['senha2'] ?? '')) $msg = 'As duas senhas não batem.';
  else {
    try {
      $dsn = getenv('LOLLA_TEST_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=' . $s['db']['name'] . ';charset=utf8mb4';
      $user = getenv('LOLLA_TEST_DSN') ? null : $s['db']['user'];
      $pass = getenv('LOLLA_TEST_DSN') ? null : $s['db']['pass'];
      $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
      if (str_starts_with($dsn, 'sqlite')) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS lolla_estado (pagina TEXT PRIMARY KEY, dados TEXT NOT NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS lolla_docs (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, categoria TEXT NOT NULL DEFAULT 'outros', nota TEXT NOT NULL DEFAULT '', arquivo_nome TEXT, mime TEXT, tamanho INTEGER, conteudo TEXT, criado_em TEXT NOT NULL)");
      } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS lolla_estado (pagina VARCHAR(20) PRIMARY KEY, dados MEDIUMTEXT NOT NULL, atualizado_em DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4');
        $pdo->exec("CREATE TABLE IF NOT EXISTS lolla_docs (id INT AUTO_INCREMENT PRIMARY KEY, titulo VARCHAR(200) NOT NULL, categoria VARCHAR(20) NOT NULL DEFAULT 'outros', nota TEXT NOT NULL, arquivo_nome VARCHAR(255) NULL, mime VARCHAR(100) NULL, tamanho INT NULL, conteudo LONGTEXT NULL, criado_em DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4");
      }
      $agora = gmdate('Y-m-d H:i:s');
      $pdo->exec('DELETE FROM lolla_estado');
      $ins = $pdo->prepare('INSERT INTO lolla_estado (pagina, dados, atualizado_em) VALUES (?, ?, ?)');
      foreach (['planner', 'roteiro', 'compras'] as $p) if (isset($s[$p])) $ins->execute([$p, json_encode($s[$p], JSON_UNESCAPED_UNICODE), $agora]);
      if ((int)$pdo->query('SELECT COUNT(*) FROM lolla_docs')->fetchColumn() === 0) {
        $d = $pdo->prepare('INSERT INTO lolla_docs (titulo, categoria, nota, criado_em) VALUES (?, ?, ?, ?)');
        foreach ($s['docs'] ?? [] as $i => $doc) $d->execute([$doc['titulo'], $doc['categoria'], $doc['nota'], gmdate('Y-m-d H:i:s', time() + $i)]);
      }
      $conf = "<?php\nreturn " . var_export(['dsn' => $dsn, 'user' => $user, 'pass' => $pass, 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT)], true) . ";\n";
      if (file_put_contents($CFG, $conf, LOCK_EX) === false) throw new RuntimeException('Não deu pra gravar a configuração.');
      @chmod($CFG, 0600);
      $feito = true;
      $msg = 'ok';
    } catch (Throwable $t) { $msg = 'Deu erro: ' . $t->getMessage(); }
  }
}
header('X-Robots-Tag: noindex');
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Configurar Lolla 2027</title>
<style>
:root{--paper:#F4F1F8;--card:#fff;--ink:#1D1330;--muted:#6B6180;--line:#E2DCEB;--hot:#D2367E;--hot-ink:#fff}
@media (prefers-color-scheme:dark){:root{--paper:#140E1F;--card:#1F1830;--ink:#F1EDF7;--muted:#A69CBB;--line:#352B4A;--hot:#FF5FA2;--hot-ink:#1A0B14}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px 16px;background:var(--paper);color:var(--ink);font:16px/1.5 ui-sans-serif,system-ui,sans-serif}
form,.card{width:100%;max-width:400px;background:var(--card);border:1px solid var(--line);border-radius:20px;padding:24px;display:grid;gap:14px}
h1{margin:0;font-size:30px;line-height:1}h1 span{color:var(--hot)}p{margin:0;color:var(--muted);font-size:14px}
label{display:grid;gap:4px;font-size:13px;font-weight:700;color:var(--muted)}input{font:inherit;color:var(--ink);background:var(--paper);border:1px solid var(--line);border-radius:10px;padding:10px 12px}
button,a.b{font:inherit;font-weight:700;border:0;border-radius:10px;padding:12px;background:var(--hot);color:var(--hot-ink);cursor:pointer;text-align:center;text-decoration:none}.m{color:var(--hot);font-weight:700}
</style></head><body>
<?php if ($feito): ?>
<div class="card"><h1>Lolla <span>2027</span></h1><p><?= $msg === 'ok' ? 'Tudo pronto! Seus dados foram importados e a senha tá definida.' : 'Esse site já foi configurado.' ?></p><a class="b" href="index.html">Abrir o planner</a></div>
<?php else: ?>
<form method="post" autocomplete="off"><h1>Lolla <span>2027</span></h1><p>Configuração do site. Isso só acontece uma vez.</p>
<label>Chave de configuração<input name="chave" required autocapitalize="off" autocorrect="off" spellcheck="false"></label>
<label>Senha que você vai usar pra entrar<input name="senha" type="password" minlength="6" required autocomplete="new-password"></label>
<label>Repete a senha<input name="senha2" type="password" minlength="6" required autocomplete="new-password"></label>
<?php if ($msg): ?><p class="m"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<button type="submit">Configurar</button></form>
<?php endif; ?>
</body></html>
