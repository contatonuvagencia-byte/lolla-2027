<?php
/* Lolla 2027: API do site. Login por senha, estado das páginas e documentos. */
declare(strict_types=1);
$HTTPS = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$CFG = __DIR__ . '/privado/config.php';
if (!is_file($CFG)) { http_response_code(503); echo json_encode(['erro' => 'setup']); exit; }
$cfg = require $CFG;

session_name('lolla');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $GLOBALS['HTTPS'], 'httponly' => true, 'samesite' => 'Lax']);
session_start();

/* "Lembrar este aparelho": cookie assinado que vale 1 ano. Trocar a senha invalida todos. */
const LEMBRA = 'lolla_lembra';
function lembra_assina(array $cfg, string $exp): string { return hash_hmac('sha256', 'lembra|' . $exp, $cfg['senha_hash']); }
function lembra_set(array $cfg, int $exp): void {
  setcookie(LEMBRA, $exp ? $exp . '.' . lembra_assina($cfg, (string)$exp) : '', ['expires' => $exp ?: 1, 'path' => '/', 'secure' => $GLOBALS['HTTPS'], 'httponly' => true, 'samesite' => 'Lax']);
}
if (empty($_SESSION['ok']) && !empty($_COOKIE[LEMBRA])) {
  [$exp, $sig] = array_pad(explode('.', (string)$_COOKIE[LEMBRA], 2), 2, '');
  if (ctype_digit($exp) && (int)$exp > time() && hash_equals(lembra_assina($cfg, $exp), $sig)) {
    session_regenerate_id(true);
    $_SESSION['ok'] = true;
    lembra_set($cfg, time() + 60 * 60 * 24 * 365);
  }
}

function db(array $cfg): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $pdo = new PDO($cfg['dsn'], $cfg['user'] ?? null, $cfg['pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  return $pdo;
}
function out($data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function body(): array { $b = json_decode(file_get_contents('php://input') ?: '{}', true); return is_array($b) ? $b : []; }

$PAGINAS = ['planner', 'roteiro', 'compras'];
$CATS = ['hospedagem', 'ingresso', 'voo', 'identidade', 'outros'];
$acao = $_GET['acao'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($acao === 'entrar' && $post) {
  $b = body();
  if (!password_verify((string)($b['senha'] ?? ''), $cfg['senha_hash'])) { sleep(2); out(['erro' => 'senha'], 401); }
  session_regenerate_id(true);
  $_SESSION['ok'] = true;
  lembra_set($cfg, time() + 60 * 60 * 24 * 365);
  out(['ok' => true]);
}
if ($acao === 'sair') { $_SESSION = []; session_destroy(); lembra_set($cfg, 0); out(['ok' => true]); }
if (empty($_SESSION['ok'])) out(['erro' => 'login'], 401);
if ($acao === 'eu') out(['ok' => true]);

/* Pedidos que mudam dados precisam vir do próprio site. */
if ($post) {
  $origem = $_SERVER['HTTP_ORIGIN'] ?? '';
  $host = $_SERVER['HTTP_HOST'] ?? '';
  if ($origem !== '' && parse_url($origem, PHP_URL_HOST) !== $host) out(['erro' => 'origem'], 403);
}

$pdo = db($cfg);
switch ($acao) {
  case 'estado':
    $p = $_GET['pagina'] ?? '';
    if (!in_array($p, $PAGINAS, true)) out(['erro' => 'pagina'], 400);
    $st = $pdo->prepare('SELECT dados FROM lolla_estado WHERE pagina = ?');
    $st->execute([$p]);
    $r = $st->fetch();
    out(['dados' => $r ? json_decode($r['dados'], true) : null]);

  case 'salvar':
    if (!$post) out(['erro' => 'metodo'], 405);
    $b = body();
    $p = $b['pagina'] ?? '';
    if (!in_array($p, $PAGINAS, true) || !is_array($b['dados'] ?? null)) out(['erro' => 'dados'], 400);
    $j = json_encode($b['dados'], JSON_UNESCAPED_UNICODE);
    if (strlen($j) > 500000) out(['erro' => 'grande'], 413);
    $pdo->prepare('DELETE FROM lolla_estado WHERE pagina = ?')->execute([$p]);
    $pdo->prepare('INSERT INTO lolla_estado (pagina, dados, atualizado_em) VALUES (?, ?, ?)')->execute([$p, $j, gmdate('Y-m-d H:i:s')]);
    out(['ok' => true]);

  case 'docs':
    $r = $pdo->query('SELECT id, titulo, categoria, nota, arquivo_nome, mime, tamanho, criado_em FROM lolla_docs ORDER BY criado_em, id')->fetchAll();
    foreach ($r as &$d) { $d['id'] = (string)$d['id']; $d['tamanho'] = $d['tamanho'] === null ? null : (int)$d['tamanho']; }
    out(['docs' => $r]);

  case 'arquivo':
    $st = $pdo->prepare('SELECT conteudo, mime FROM lolla_docs WHERE id = ?');
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $r = $st->fetch();
    if (!$r || !$r['conteudo']) out(['erro' => 'sem arquivo'], 404);
    out(['conteudo' => $r['conteudo'], 'mime' => $r['mime']]);

  case 'doc_novo':
  case 'doc_editar':
    if (!$post) out(['erro' => 'metodo'], 405);
    $b = body();
    $campos = [];
    foreach (['titulo', 'categoria', 'nota', 'arquivo_nome', 'mime', 'tamanho', 'conteudo'] as $k) if (array_key_exists($k, $b)) $campos[$k] = $b[$k];
    if (isset($campos['categoria']) && !in_array($campos['categoria'], $CATS, true)) out(['erro' => 'categoria'], 400);
    if (isset($campos['conteudo']) && strlen((string)$campos['conteudo']) > 7000000) out(['erro' => 'grande'], 413);
    if ($acao === 'doc_novo') {
      if (trim((string)($campos['titulo'] ?? '')) === '') out(['erro' => 'titulo'], 400);
      $campos += ['categoria' => 'outros', 'nota' => ''];
      $campos['criado_em'] = gmdate('Y-m-d H:i:s');
      $cols = array_keys($campos);
      $pdo->prepare('INSERT INTO lolla_docs (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($campos));
      out(['ok' => true, 'id' => (string)$pdo->lastInsertId()]);
    }
    if (!$campos) out(['erro' => 'nada'], 400);
    $sets = implode(',', array_map(fn($k) => "$k = ?", array_keys($campos)));
    $pdo->prepare("UPDATE lolla_docs SET $sets WHERE id = ?")->execute([...array_values($campos), (int)($b['id'] ?? 0)]);
    out(['ok' => true]);

  case 'doc_apagar':
    if (!$post) out(['erro' => 'metodo'], 405);
    $pdo->prepare('DELETE FROM lolla_docs WHERE id = ?')->execute([(int)(body()['id'] ?? 0)]);
    out(['ok' => true]);
}
out(['erro' => 'acao'], 404);
