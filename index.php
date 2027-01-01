<?php
/* Karaoke de casa. Necessita partida.php a la mateixa carpeta.
   Les dades es guarden al costat, a karaoke-dades.php (no es pot llegir des de fora). */
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

require __DIR__ . '/partida.php';

const FITXER = __DIR__ . '/karaoke-dades.php';
const CAP = "<?php http_response_code(404); exit; ?>\n";
const MAX_PER_MOBIL = 5;
const MAX_CUA = 100;
const MAX_JUGADORS = 80;
const AVATARS = ['🦊','🐼','🐸','🦁','🐯','🐷','🐮','🐔','🐙','🦄','🐝','🦋','🐢','🐬','🦈','🦖','🐲','🦉','🦜','🐧',
    '🐺','🐨','🐵','🦔','👽','🤖','👻','🤠','😎','🥳','🤡','🧙','🧛','🧜','🦸','🎸','👑','🌵','🍕','⚡'];

/* ---------- Dades ---------- */

/** Obre les dades amb bloqueig, executa $f(&$d) i desa si han canviat. */
function dades(callable $f) {
    $h = @fopen(FITXER, 'c+');
    if (!$h) throw new RuntimeException('El servidor no pot escriure en aquesta carpeta. Dona-li permisos d\'escriptura.');
    flock($h, LOCK_EX);
    try {
        $txt = (string)stream_get_contents($h);
        $d = json_decode(substr($txt, strlen(CAP)), true) ?: [];
        $abans = $d;
        $r = $f($d);
        if ($d !== $abans) {
            $nou = CAP . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            rewind($h);
            ftruncate($h, 0);
            fwrite($h, $nou);
            fflush($h);
        }
        return $r;
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

class Avis extends Exception {}

function festa_nova(array &$d, bool $partida = true): void {
    $d['codi'] = bin2hex(random_bytes(4));
    $d['ara'] = null;
    $d['cua'] = [];
    $d['fetes'] = [];
    $d['jugadors'] = [];
    $d['avatars'] = [];
    $d['orella'] = ''; // mòbil fix que puntua totes les cançons
    $d['joc'] = $partida ? ['fase' => 'sala', 'ronda' => 0, 'jug' => [], 'cancons' => [], 'comodi' => [], 'usades' => []] : null;
}

function es_amfitrio(array $d): bool {
    return isset($d['secret'], $_COOKIE['karaoke'])
        && hash_equals(hash_hmac('sha256', 'amfitrio', $d['secret']), (string)$_COOKIE['karaoke']);
}

function posa_cookie(string $secret): void {
    setcookie('karaoke', hash_hmac('sha256', 'amfitrio', $secret), [
        'expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

function retalla(string $s, int $n): string {
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    return preg_match('/^.{0,' . $n . '}/us', $s, $m) ? $m[0] : '';
}

function mitjana(array $vots): ?float {
    return $vots ? round(array_sum($vots) / count($vots), 1) : null;
}

function minuscules(string $s): string {
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** Nota d'una actuació: mitjana entre el públic i la màquina, o la que hi hagi. */
function nota_final(array $a): ?float {
    if (($a['ronda'] ?? 0) === 4) return mitjana($a['vots']);
    $n = array_filter([mitjana($a['vots']), $a['maquina'] ?? null], fn($x) => $x !== null);
    return mitjana($n);
}

/** Avatar del jugador que es diu així; els grups en tenen un de comú. */
function avatar(array $d, string $qui): string {
    foreach ($d['jugadors'] ?? [] as $k => $n) {
        if (minuscules($n) === minuscules($qui)) return $d['avatars'][$k] ?? '🎤';
    }
    return '👥';
}

/** Mitjana de totes les cançons puntuades de cada nom, inclosa la que s'acaba de cantar. */
function classificacio(array $d): array {
    if (en_joc($d)) return classificacio_joc($d);
    $fetes = $d['fetes'];
    if (!empty($d['ara']['rev'])) $fetes[] = ['qui' => $d['ara']['qui'], 'nota' => nota_final($d['ara'])];
    $per = [];
    foreach ($fetes as $x) {
        if ($x['nota'] === null) continue;
        $k = 'n' . minuscules($x['qui']);
        $per[$k]['qui'] ??= $x['qui'];
        $per[$k]['notes'][] = $x['nota'];
    }
    $r = array_map(fn($x) => ['qui' => $x['qui'], 'av' => avatar($d, $x['qui']), 'nota' => mitjana($x['notes']), 'n' => count($x['notes'])], array_values($per));
    usort($r, fn($a, $b) => [$b['nota'], $b['n']] <=> [$a['nota'], $a['n']]);
    return $r;
}

function baixa(string $url): array {
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $cos = curl_exec($c);
        $codi = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    } else {
        $cos = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]));
        $codi = isset($http_response_header[0]) && preg_match('/ (\d{3})/', $http_response_header[0], $m) ? (int)$m[1] : 0;
    }
    return [$codi, json_decode((string)$cos, true)];
}

/** Més «m'agrada» primer; els que no diuen que siguin karaoke van darrere, per molt populars que siguin. */
function per_likes(array $r): array {
    $kar = fn($x) => (int)preg_match('/karaoke|instrumental|sing.?along|backing|playback|sin voz/iu', $x['titol'] . ' ' . $x['canal']);
    usort($r, fn($a, $b) => [$kar($b), $b['likes'] ?? -1] <=> [$kar($a), $a['likes'] ?? -1]);
    return $r;
}

/** Aquest mòbil és d'algú que canta la cançó? */
function canta(array $x, string $mobil): bool {
    return $mobil !== '' && (isset($x['jug']) ? in_array('m' . $mobil, $x['jug'], true) : $x['mobil'] === $mobil);
}

/** Vídeos de karaoke per a una cerca, amb memòria per no gastar quota. */
function cerca_yt(array $d, string $q): array {
    $q = retalla($q, 80);
    if ($q === '') throw new Avis('Escriu una cançó o un artista.');
    if ($d['clau'] === '') throw new Avis('El cercador no està activat. Enganxa un enllaç de YouTube.');
    if (!preg_match('/karaoke/i', $q)) $q .= ' karaoke';
    $k = 'l' . md5(strtolower($q));
    if (isset($d['cerques'][$k])) return $d['cerques'][$k];
    [$codi, $j] = baixa('https://www.googleapis.com/youtube/v3/search?' . http_build_query([
        'part' => 'snippet', 'type' => 'video', 'videoEmbeddable' => 'true', 'maxResults' => 25, 'q' => $q, 'key' => $d['clau'],
    ]));
    if ($codi !== 200) {
        $motiu = $j['error']['errors'][0]['reason'] ?? '';
        if (in_array($motiu, ['quotaExceeded', 'rateLimitExceeded', 'dailyLimitExceeded'], true)) throw new Avis('S\'han acabat les cerques d\'avui. Encara pots enganxar enllaços de YouTube.');
        throw new Avis('YouTube no ha acceptat la cerca. Revisa la clau de Google.');
    }
    $r = [];
    foreach ($j['items'] ?? [] as $i) {
        if (!isset($i['id']['videoId'])) continue;
        $r[] = ['id' => $i['id']['videoId'],
                'titol' => html_entity_decode($i['snippet']['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'canal' => html_entity_decode($i['snippet']['channelTitle'], ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }
    if ($r) {
        [$codi, $j] = baixa('https://www.googleapis.com/youtube/v3/videos?' . http_build_query(['part' => 'status,contentDetails,statistics', 'id' => implode(',', array_column($r, 'id')), 'key' => $d['clau']]));
        if ($codi === 200 && !empty($j['items'])) {
            $bons = [];
            $likes = [];
            foreach ($j['items'] as $v) {
                $reg = $v['contentDetails']['regionRestriction'] ?? [];
                if (($v['status']['embeddable'] ?? true) && !in_array('ES', $reg['blocked'] ?? [], true) && (!isset($reg['allowed']) || in_array('ES', $reg['allowed'], true))) $bons[] = $v['id'];
                $likes[$v['id']] = isset($v['statistics']['likeCount']) ? (int)$v['statistics']['likeCount'] : null;
            }
            $r = array_values(array_filter($r, fn($x) => in_array($x['id'], $bons, true)));
            foreach ($r as &$x) $x['likes'] = $likes[$x['id']] ?? null;
            unset($x);
        }
    }
    dades(function (&$d) use ($k, $r) {
        $d['cerques'][$k] = $r;
        if (count($d['cerques']) > 200) $d['cerques'] = array_slice($d['cerques'], -150, null, true);
    });
    return $r;
}

function estat(array $d, string $mobil): array {
    $item = function ($x) use ($d, $mobil) {
        $grup = $x['jug'] ?? null; // a la partida, els noms surten dels jugadors
        return ['qid' => $x['qid'], 'id' => $x['id'], 'titol' => $x['titol'] !== '' ? $x['titol'] : 'Cançó per triar',
            'qui' => $grup ? noms_de($d, $grup) : $x['qui'], 'av' => $grup ? avatars_de($d, $grup) : avatar($d, $x['qui']),
            'meva' => canta($x, $mobil), 'puntua' => $mobil !== '' && $x['mobil'] === $mobil];
    };
    $ara = null;
    if (!empty($d['ara'])) {
        $ara = $item($d['ara']) + [
            'nvots' => count($d['ara']['vots']), 'mitjana' => mitjana($d['ara']['vots']),
            'meuVot' => $d['ara']['vots']['m' . $mobil] ?? 0,
            'ini' => !empty($d['ara']['ini']), 'fi' => !empty($d['ara']['fi']), // la nota de la màquina no s'ensenya fins al final
            'maquina' => !empty($d['ara']['fi']) && ($d['ara']['ronda'] ?? 0) !== 4 ? $d['ara']['maquina'] ?? null : null, 'det' => !empty($d['ara']['rev']) && ($d['ara']['ronda'] ?? 0) !== 4 ? $d['ara']['det'] ?? null : null, 'final' => !empty($d['ara']['fi']) ? nota_final($d['ara']) : null,
        ];
    }
    $jug = $d['jugadors'] ?? [];
    $or = $d['orella'] ?? '';
    // Vots que la tele espera al final: a la partida, els de tots els rivals; si no, el de qui deixa el mòbil a l'altaveu.
    $falten = [];
    if (!empty($d['ara']['fi'])) {
        $han = en_joc($d) ? claus($d) : ($or !== '' && isset($jug['m' . $or]) ? ['m' . $or] : []);
        $falten = array_values(array_filter($han, fn($k) => !canta($d['ara'], substr($k, 1)) && !isset($d['ara']['vots'][$k])));
    }
    if ($ara && en_joc($d)) $ara += estat_ara($d, $mobil);
    return ['ara' => $ara, 'cua' => array_map($item, $d['cua']), 'classificacio' => classificacio($d),
            'jugadors' => array_values($jug), 'orella' => $or !== '', 'soc' => $or !== '' && $or === $mobil, 'falta' => $falten ? noms_de($d, $falten) : '', 'faltaAv' => count($falten) === 1 ? avatars_de($d, $falten) : '',
            'faltaOr' => $or !== '' && in_array('m' . $or, $falten, true), 'joc' => en_joc($d) ? estat_joc($d, $mobil) : null,
            'jo' => $jug['m' . $mobil] ?? '',
            'avatars' => array_map(fn($n) => avatar($d, $n), array_values($jug)), 'joAv' => $d['avatars']['m' . $mobil] ?? '',
            'cerca' => $d['clau'] !== '', 'amfitrio' => es_amfitrio($d), 'codi' => es_amfitrio($d) ? $d['codi'] : ''];
}

/* ---------- API ---------- */

function api(string $accio, array $p): array {
    $mobil = preg_match('/^[a-z0-9]{6,40}$/', (string)($p['mobil'] ?? '')) ? (string)$p['mobil'] : '';

    if ($accio === 'instala') {
        $pas = (string)($p['pas'] ?? '');
        if (strlen($pas) < 4) throw new Avis('La contrasenya ha de tenir almenys 4 caràcters.');
        return dades(function (&$d) use ($pas, $p) {
            if (isset($d['pas'])) throw new Avis('Ja està configurat.');
            $d = ['pas' => password_hash($pas, PASSWORD_DEFAULT), 'secret' => bin2hex(random_bytes(24)),
                  'clau' => trim((string)($p['clau'] ?? '')), 'cerques' => []];
            festa_nova($d);
            posa_cookie($d['secret']);
            return ['ok' => true];
        });
    }

    $d = dades(fn(&$d) => $d);
    if (!isset($d['pas'])) throw new Avis('Encara no està configurat.');

    if ($accio === 'entra') {
        if (!password_verify((string)($p['pas'] ?? ''), $d['pas'])) {
            sleep(1);
            throw new Avis('Contrasenya incorrecta.');
        }
        posa_cookie($d['secret']);
        return ['ok' => true];
    }

    $amf = es_amfitrio($d);
    if (!$amf && !hash_equals($d['codi'], (string)($p['s'] ?? ''))) {
        throw new Avis('Aquesta festa ja s\'ha acabat. Torna a escanejar el QR de la tele.');
    }

    if (en_joc($d) && ($r = api_joc($accio, $p, $d, $mobil, $amf)) !== null) return $r;

    switch ($accio) {
        case 'estat':
            return estat($d, $mobil);

        case 'juga':
            $nom = retalla((string)($p['nom'] ?? ''), 30);
            if ($nom === '') throw new Avis('Escriu el teu nom.');
            if ($mobil === '') throw new Avis('Torna a carregar la pàgina.');
            $av = (string)($p['av'] ?? '');
            return dades(function (&$d) use ($nom, $av, $mobil) {
                $d['jugadors'] ??= [];
                $d['avatars'] ??= [];
                $abans = $d['jugadors']['m' . $mobil] ?? '';
                foreach ($d['jugadors'] as $k => $n) {
                    if ($k !== 'm' . $mobil && minuscules($n) === minuscules($nom)) throw new Avis('Ja hi ha algú que es diu ' . $n . '. Afegeix-hi una inicial.');
                }
                if ($abans === '' && count($d['jugadors']) >= MAX_JUGADORS) throw new Avis('Ja no hi cap ningú més.');
                $altres = $d['avatars'];
                unset($altres['m' . $mobil]);
                $lliures = array_values(array_diff(AVATARS, $altres)) ?: AVATARS; // si s'acaben, es poden repetir
                if (!in_array($av, AVATARS, true)) $av = $d['avatars']['m' . $mobil] ?? $lliures[array_rand($lliures)];
                if (!in_array($av, $lliures, true)) throw new Avis('Algú acaba de triar aquest avatar. Agafa\'n un altre.');
                $d['avatars']['m' . $mobil] = $av;
                $d['jugadors']['m' . $mobil] = $nom;
                if ($abans !== '') { // si canvia de nom, no perd les cançons ni la nota
                    $canvia = function (&$x) use ($mobil, $abans, $nom) {
                        if (($x['mobil'] ?? '') === $mobil && $x['qui'] === $abans) $x['qui'] = $nom;
                    };
                    foreach ($d['cua'] as &$x) $canvia($x);
                    unset($x);
                    foreach ($d['fetes'] as &$x) $canvia($x);
                    unset($x);
                    if ($d['ara']) $canvia($d['ara']);
                }
                return estat($d, $mobil);
            });

        case 'cerca':
            return ['r' => per_likes(cerca_yt($d, (string)($p['q'] ?? '')))];

        case 'enllac':
            if (!preg_match('~(?:youtu\.be/|[?&]v=|/shorts/|/embed/|/live/)([\w-]{11})~', (string)($p['url'] ?? ''), $m)) throw new Avis('Això no sembla un enllaç de YouTube.');
            [$codi, $j] = baixa('https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $m[1]));
            if ($codi !== 200 || !isset($j['title'])) throw new Avis('Aquest vídeo no existeix o no es pot reproduir aquí.');
            return ['r' => [['id' => $m[1], 'titol' => $j['title'], 'canal' => $j['author_name'] ?? '']]];

        case 'demana':
            $id = (string)($p['id'] ?? '');
            $qui = retalla((string)($p['qui'] ?? ''), 30);
            $titol = retalla((string)($p['titol'] ?? ''), 150);
            if (!preg_match('/^[\w-]{11}$/', $id) || $titol === '') throw new Avis('Falta la cançó.');
            if ($qui === '') throw new Avis('Escriu qui canta.');
            return dades(function (&$d) use ($id, $qui, $titol, $mobil, $amf) {
                if (!isset($d['jugadors']['m' . $mobil])) throw new Avis('Primer entra amb el teu nom.');
                if (count($d['cua']) >= MAX_CUA) throw new Avis('La cua és plena.');
                $meves = count(array_filter($d['cua'], fn($x) => $x['mobil'] === $mobil));
                if (!$amf && $meves >= MAX_PER_MOBIL) throw new Avis('Ja tens ' . MAX_PER_MOBIL . ' cançons a la cua. Canta\'n una primer!');
                $d['cua'][] = ['qid' => bin2hex(random_bytes(5)), 'id' => $id, 'titol' => $titol, 'qui' => $qui, 'mobil' => $mobil];
                return estat($d, $mobil);
            });

        case 'treu':
            return dades(function (&$d) use ($p, $mobil, $amf) {
                $d['cua'] = array_values(array_filter($d['cua'], fn($x) =>
                    $x['qid'] !== ($p['qid'] ?? '') || !($amf || ($mobil !== '' && $x['mobil'] === $mobil))));
                return estat($d, $mobil);
            });

        case 'vota':
            return dades(function (&$d) use ($p, $mobil) {
                $v = $p['vot'] ?? null;
                if ($mobil !== '' && is_numeric($v) && $v >= 1 && $v <= 10 && $d['ara'] && $d['ara']['qid'] === ($p['qid'] ?? '')) {
                    if (canta($d['ara'], $mobil)) throw new Avis('No et pots votar a tu mateix!');
                    $d['ara']['vots']['m' . $mobil] = round((float)$v, 1);
                }
                return estat($d, $mobil);
            });
    }

    if ($accio === 'maquina') { // nota provisional que envia el mòbil de qui canta
        return dades(function (&$d) use ($p, $mobil) {
            $n = $p['nota'] ?? null;
            if ($mobil !== '' && is_numeric($n) && $d['ara'] && $d['ara']['qid'] === ($p['qid'] ?? '')
                && (($d['orella'] ?? '') ?: $d['ara']['mobil']) === $mobil && empty($d['ara']['fi'])) {
                if (is_numeric($p['afi'] ?? null)) $d['ara']['afi'] = round(max(0, min(1, (float)$p['afi'])), 3);
                $det = is_array($p['det'] ?? null) ? array_slice(array_values($p['det']), 0, 4) : [];
                if (count($det) === 4) $d['ara']['det'] = array_map(fn($x) => round(max(0, min(1, (float)$x)), 2), $det);
                $d['ara']['maquina'] = round(max(1, min(10, (float)$n)), 1);
            }
            return ['ok' => true];
        });
    }

    if (!$amf) throw new Avis('Això només ho pot fer l\'amfitrió.');

    switch ($accio) {
        case 'seguent': // «de» evita saltar dues cançons si arriben dues ordres alhora
            return dades(function (&$d) use ($p, $mobil) {
                if (($d['ara']['qid'] ?? '') === (string)($p['de'] ?? '')) {
                    if ($d['ara']) {
                        if (en_joc($d)) desa_actuacio($d);
                        else $d['fetes'][] = ['titol' => $d['ara']['titol'], 'qui' => $d['ara']['qui'], 'nota' => nota_final($d['ara']), 'mobil' => $d['ara']['mobil']];
                    }
                    $s = array_shift($d['cua']);
                    $d['ara'] = $s ? $s + ['vots' => []] : null;
                    if (!$s && en_joc($d) && $d['joc']['fase'] === 'canta') $d['joc']['fase'] = $d['joc']['ronda'] === 5 ? 'final' : 'resum';
                }
                return estat($d, $mobil);
            });

        case 'fi': // el vídeo s'ha acabat: es tanca la nota de la màquina
            return dades(function (&$d) use ($p, $mobil) {
                if ($d['ara'] && $d['ara']['qid'] === ($p['qid'] ?? '')) $d['ara']['fi'] = true;
                return estat($d, $mobil);
            });

        case 'ini': // ara comença el vídeo: abans no cal escoltar
            return dades(function (&$d) use ($p, $mobil) {
                if ($d['ara'] && $d['ara']['qid'] === ($p['qid'] ?? '')) $d['ara']['ini'] = true;
                return estat($d, $mobil);
            });

        case 'revela': // la tele ensenya la nota: ja pot entrar a la classificació
            return dades(function (&$d) use ($p, $mobil) {
                if ($d['ara'] && $d['ara']['qid'] === ($p['qid'] ?? '')) $d['ara']['rev'] = true;
                return estat($d, $mobil);
            });

        case 'alternativa': // el vídeo no es pot reproduir: en provem un altre de la mateixa cançó
            $qid = (string)($p['qid'] ?? '');
            $a = $d['ara'];
            if (!$a || $a['qid'] !== $qid || $a['id'] !== ($p['id'] ?? '')) return estat($d, $mobil);
            $alt = $a['alt'] ?? [];
            if (!$alt && empty($a['recerca'])) {
                try { $alt = array_slice(array_diff(array_column(cerca_yt($d, $a['titol']), 'id'), [$a['id']]), 0, 9); } catch (Avis $e) {}
            }
            return dades(function (&$d) use ($qid, $alt, $mobil) {
                if ($d['ara'] && $d['ara']['qid'] === $qid && $alt) {
                    $d['ara']['id'] = array_shift($alt);
                    $d['ara']['alt'] = $alt;
                    $d['ara']['recerca'] = true;
                }
                return estat($d, $mobil);
            });

        case 'orella':
            return dades(function (&$d) use ($p, $mobil) {
                if (!empty($p['on'])) $d['orella'] = $mobil;
                else $d['orella'] = '';
                return estat($d, $mobil);
            });

        case 'puja':
            return dades(function (&$d) use ($p, $mobil) {
                foreach ($d['cua'] as $i => $x) {
                    if ($x['qid'] === ($p['qid'] ?? '')) {
                        array_splice($d['cua'], $i, 1);
                        array_unshift($d['cua'], $x);
                        break;
                    }
                }
                return estat($d, $mobil);
            });

        case 'festanova':
            return dades(function (&$d) use ($p) { festa_nova($d, empty($p['lliure'])); return ['ok' => true]; });

        case 'clau':
            return dades(function (&$d) use ($p) { $d['clau'] = trim((string)($p['clau'] ?? '')); return ['ok' => true]; });
    }
    throw new Avis('Acció desconeguda.');
}

header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Avis('Petició no vàlida.');
        $r = api((string)$_GET['api'], json_decode((string)file_get_contents('php://input'), true) ?: []);
    } catch (Avis | RuntimeException $e) {
        $r = ['error' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('Karaoke: ' . $e->getMessage());
        $r = ['error' => 'Hi ha hagut un error al servidor.'];
    }
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/* ---------- Quina pantalla toca ---------- */
$greu = '';
try { $d = dades(fn(&$d) => $d); } catch (RuntimeException $e) { $d = []; $greu = $e->getMessage(); }
$amf = es_amfitrio($d);
$s = (string)($_GET['s'] ?? '');
if ($greu) $vista = 'greu';
elseif (!isset($d['pas'])) $vista = 'instala';
elseif ($s !== '') $vista = 'mobil';
elseif (!$amf) $vista = 'entra';
elseif (isset($_GET['tv'])) $vista = 'tv';
else $vista = 'inici';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$enllac = $amf ? $base . '?s=' . $d['codi'] : '';
$js = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Karaoke</title>
<link href="https://fonts.googleapis.com/css2?family=Bowlby+One&family=Figtree:wght@400;600;800&display=swap" rel="stylesheet">
<style>
:root { --fons:#1d0f40; --pla:#33206b; --vora:#6a45b8; --crema:#fff6e6; --fluix:#cbbcf0; --groc:#ffd23f; --corall:#ff5c9a; --cel:#4fd8e8; --verd:#7be495; }
* { box-sizing:border-box; margin:0; }
[hidden] { display:none !important; }
body { background:var(--fons); color:var(--crema); font:16px/1.4 Figtree,system-ui,sans-serif; min-height:100vh; }
h1,h2,.gran { font-family:"Bowlby One",Impact,sans-serif; font-weight:400; line-height:1.1; }
button,input { font:inherit; }
button,.boto { border:0; border-radius:12px; padding:12px 18px; min-height:46px; font-weight:800; background:var(--groc); color:#2a2100; cursor:pointer; text-decoration:none; display:inline-block; text-align:center; }
button.suau,.boto.suau { background:var(--pla); color:var(--crema); border:1px solid var(--vora); }
button:disabled { opacity:.5; }
button:focus-visible,input:focus-visible,a:focus-visible { outline:3px solid var(--corall); outline-offset:2px; }
input { width:100%; padding:12px 14px; min-height:48px; border-radius:12px; border:1px solid var(--vora); background:#120828; color:var(--crema); }
input::placeholder { color:#a593d3; }
label { display:block; font-weight:600; margin-bottom:6px; }
.nota { color:var(--fluix); font-size:14px; }
.pagina { max-width:560px; margin:0 auto; padding:22px 16px 90px; }
.pagina h1 { font-size:32px; margin-bottom:16px; }
.pagina h2 { font-size:19px; margin:30px 0 10px; }
.camp { margin-bottom:16px; }
.fila { display:flex; gap:8px; }
.fila input { flex:1; min-width:0; }
.llista { list-style:none; padding:0; }
.llista li { display:flex; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid var(--pla); }
.llista img { width:88px; aspect-ratio:16/9; object-fit:cover; border-radius:8px; flex:none; }
.llista .txt { flex:1; min-width:0; overflow-wrap:anywhere; }
.llista .txt b { display:block; font-size:15px; }
.llista .txt span { color:var(--fluix); font-size:14px; }
.llista button { padding:8px 12px; min-height:44px; flex:none; }
.ara { background:var(--pla); border-radius:16px; padding:16px; }
.ara .gran { font-size:22px; color:var(--groc); overflow-wrap:anywhere; }
.llista .punts { font-weight:800; color:var(--groc); flex:none; }
#mNivell { height:14px; border-radius:7px; background:var(--fons); overflow:hidden; margin-top:12px; }
#mNivell div { height:100%; width:100%; background:var(--groc); transform:scaleX(0); transform-origin:left; }
#mDet li { padding:8px 0; border-color:var(--vora); justify-content:space-between; }
#tOpc button { display:block; width:100%; margin-bottom:8px; background:var(--pla); color:var(--crema); border:2px solid var(--vora); text-align:left; }
#tOpc button[aria-pressed=true] { border-color:var(--groc); background:var(--vora); }
#avatars { display:grid; grid-template-columns:repeat(auto-fill,minmax(50px,1fr)); gap:8px; }
#avatars button { padding:0; height:52px; font-size:28px; background:var(--pla); border:2px solid transparent; }
#avatars button[aria-pressed=true] { border-color:var(--groc); background:var(--vora); }
#avatars button:disabled { opacity:.2; }
#vots { margin-top:14px; }
.vot { align-items:center; justify-content:space-between; }
.vot button { width:52px; padding:0; font-size:24px; background:var(--fons); }
#vNum { font-size:42px; font-variant-numeric:tabular-nums; }
#vBarra { padding:0; border:0; background:none; accent-color:var(--groc); margin:6px 0 10px; }
#avis { position:fixed; left:16px; right:16px; bottom:16px; max-width:528px; margin:auto; padding:14px 16px; border-radius:12px; background:var(--crema); color:#2a1658; font-weight:600; z-index:9; }

/* Festa */
body { background-image:url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%2246%22 viewBox=%220 0 200 46%22%3E%3Cpath d=%22M0 4Q100 42 200 4%22 fill=%22none%22 stroke=%22%236a45b8%22 stroke-width=%222%22/%3E%3Cg fill=%22%23ffd23f%22%3E%3Ccircle cx=%2225%22 cy=%2222%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M22 13h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%2225%22 cy=%2223%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%23ff5c9a%22%3E%3Ccircle cx=%2275%22 cy=%2231%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M72 22h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%2275%22 cy=%2232%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%234fd8e8%22%3E%3Ccircle cx=%22125%22 cy=%2231%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M122 22h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%22125%22 cy=%2232%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%237be495%22%3E%3Ccircle cx=%22175%22 cy=%2222%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M172 13h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%22175%22 cy=%2223%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3C/svg%3E"),radial-gradient(90% 60% at 100% 0,#4a1f7a 0,transparent 70%),radial-gradient(90% 60% at 0 100%,#3a1268 0,transparent 70%); background-repeat:repeat-x,no-repeat,no-repeat; background-attachment:scroll,fixed,fixed; }
.pagina { padding-top:58px; }
.pagina h1 { color:var(--groc); }
.ara { border:1px solid var(--vora); }
#compte { display:block; margin-top:.4vw; color:var(--groc); font-variant-numeric:tabular-nums; }
.foc { position:absolute; width:22vw; z-index:0; opacity:0; animation:foc 4.5s ease-out infinite; }
@keyframes foc { 0% { transform:scale(.05); opacity:0; } 12% { opacity:.75; } 55% { transform:scale(1); opacity:.35; } 80%,100% { transform:scale(1.08) translateY(1vw); opacity:0; } }
.detall { display:grid; grid-template-columns:1fr 1fr; gap:.9vw 2.4vw; }
.detall div { display:grid; grid-template-columns:1fr auto; font-size:1.7vw; font-weight:600; row-gap:.3vw; text-align:left; }
.detall b { color:var(--groc); }
.detall u { grid-column:span 2; height:1vw; border-radius:.5vw; background:var(--pla); overflow:hidden; }
.detall i { display:block; height:100%; border-radius:.5vw; background:var(--corall); }
.detall div:nth-child(2) i { background:var(--cel); } .detall div:nth-child(3) i { background:var(--verd); } .detall div:nth-child(4) i { background:var(--groc); }

/* Tele */
.tv { height:100vh; display:grid; grid-template-columns:1fr 23vw; overflow:hidden; }
#escena { position:relative; background:#000; min-width:0; display:flex; flex-direction:column; }
#video { position:relative; flex:1; min-height:0; }
#banda { flex:none; background:linear-gradient(90deg,var(--groc),#ff9ec4,var(--groc)); color:#2a2100; padding:1.4vw 2vw; text-align:center; font-size:3.3vw; line-height:1.15; font-weight:800; }
#banda.nou { animation:nou .5s 6 alternate; }
@keyframes nou { to { background:var(--corall); } }
#video iframe { position:absolute; inset:0; width:100%; height:100%; border:0; }
#cartell { position:absolute; inset:0; z-index:2; overflow:hidden; background:url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%2246%22 viewBox=%220 0 200 46%22%3E%3Cpath d=%22M0 4Q100 42 200 4%22 fill=%22none%22 stroke=%22%236a45b8%22 stroke-width=%222%22/%3E%3Cg fill=%22%23ffd23f%22%3E%3Ccircle cx=%2225%22 cy=%2222%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M22 13h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%2225%22 cy=%2223%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%23ff5c9a%22%3E%3Ccircle cx=%2275%22 cy=%2231%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M72 22h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%2275%22 cy=%2232%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%234fd8e8%22%3E%3Ccircle cx=%22125%22 cy=%2231%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M122 22h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%22125%22 cy=%2232%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3Cg fill=%22%237be495%22%3E%3Ccircle cx=%22175%22 cy=%2222%22 r=%2211%22 opacity=%22.22%22/%3E%3Cpath d=%22M172 13h6v4h-6z%22 fill=%22%23cbbcf0%22/%3E%3Cellipse cx=%22175%22 cy=%2223%22 rx=%225%22 ry=%227%22/%3E%3C/g%3E%3C/svg%3E") top/16vw auto repeat-x,radial-gradient(70% 70% at 50% 45%,#4b2391 0,var(--fons) 100%); display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; padding:4vw; gap:1.6vw; }
#cartell .sobre { font-size:2vw; font-weight:600; color:var(--fluix); }
#cartell .gran { font-size:6vw; color:var(--groc); overflow-wrap:anywhere; max-width:100%; }
#cartell .sota { font-size:2.1vw; max-width:60vw; }
#cartell button { font-size:1.8vw; padding:1.2vw 2.6vw; }
#lateral { background:linear-gradient(200deg,#4a1f7a,var(--fons) 45%); padding:1.4vw; display:flex; flex-direction:column; gap:1.1vw; min-height:0; }
#entrada { display:flex; align-items:center; gap:1vw; flex:none; }
#qr { background:#fff; border-radius:.7vw; padding:.4vw; width:10vw; flex:none; }
#qr svg { display:block; width:100%; height:auto; }
#lateral .crida { font-size:1.35vw; font-weight:800; }
#jugadors { list-style:none; padding:0; flex:1; min-height:0; overflow:hidden; align-content:start; display:grid; grid-template-columns:minmax(0,1fr); }
#jugadors li { display:flex; gap:.5vw; align-items:baseline; font-size:1.45vw; line-height:1.3; padding:.3vw 0; border-bottom:1px solid var(--pla); }
#jugadors span { flex:1; min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-weight:600; }
#jugadors b { color:var(--groc); font-variant-numeric:tabular-nums; }
#jugadors.molts { grid-template-columns:repeat(2,minmax(0,1fr)); column-gap:1vw; }
#jugadors.molts li { font-size:1.1vw; padding:.35vw 0; }
#cAv { font-size:9vw; line-height:1; }
#cExtra { width:62vw; max-width:100%; font-size:2vw; }
#cExtra .opc { display:flex; justify-content:space-between; gap:2vw; background:var(--pla); border-radius:1vw; padding:1.3vw 1.8vw; margin-bottom:1vw; font-size:2.5vw; font-weight:800; text-align:left; }
#cExtra .opc b { color:var(--groc); }
#cExtra .repte { background:linear-gradient(100deg,var(--groc),#ff9ec4); color:#2a2100; border-radius:1.4vw; padding:2.4vw; font-size:4.4vw; line-height:1.15; font-weight:800; }
#cExtra .gent { display:grid; grid-template-columns:1fr 1fr; gap:.8vw 2vw; text-align:left; }
#cExtra .gent div { display:flex; gap:1vw; align-items:center; background:var(--pla); border-radius:.8vw; padding:.7vw 1.1vw; font-weight:600; }
#cExtra .gent span { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
#cExtra .gent i { font-style:normal; font-size:1.5vw; color:var(--fluix); }
#cExtra .gent i.si { color:var(--groc); }
#cExtra .gent button { padding:.2vw .8vw; min-height:0; font-size:1.3vw; background:none; color:var(--fluix); }
#cExtra .mou { margin-top:1.6vw; }
#cExtra .gent .premi { display:grid; grid-template-columns:4vw 1fr; text-align:left; column-gap:1vw; align-items:center; background:var(--pla); border-radius:.8vw; padding:.8vw 1.1vw; }
#cExtra .gent .premi > span { font-size:3vw; grid-row:span 2; }
#cExtra .premi b { font-size:1.9vw; color:var(--groc); }
#cExtra .premi small { font-size:1.35vw; color:var(--fluix); }
#cartell.dens { gap:1vw; padding:2vw; }
#cartell.dens .gran { font-size:4vw; }
#cartell.dens #cClas li { padding:.35vw 0; font-size:1.8vw; }
#ronda { flex:none; background:var(--pla); border-radius:.7vw; padding:.6vw .9vw; font-size:1.15vw; font-weight:800; }
#ronda b { color:var(--groc); float:right; font-variant-numeric:tabular-nums; }
.paper { position:absolute; top:-4vw; width:1vw; height:1.8vw; animation:cau 5s linear infinite; }
@keyframes cau { to { transform:translateY(110vh) rotate(900deg); } }
#cartell > :not(.foc) { position:relative; z-index:1; }
#cartell > button { align-self:center; }
@media (prefers-reduced-motion:reduce) { .paper { display:none; } .foc { animation:none; opacity:.35; } #banda.nou { animation:none; } }
#cClas { list-style:none; padding:0; width:52vw; }
#cClas li { display:flex; gap:1.4vw; align-items:baseline; font-size:2.3vw; padding:.7vw 0; border-bottom:1px solid var(--vora); text-align:left; }
#cClas b { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
#cClas i { font-style:normal; font-weight:800; color:var(--groc); }
#cClas li:first-child { font-size:3.2vw; }
#cartell.clas .gran { font-size:3.6vw; color:var(--crema); }
#cuaTv { list-style:none; padding:0; flex:none; }
#cuaTv li { padding:.45vw 0; border-top:1px solid var(--vora); font-size:1.05vw; }
#cuaTv .cap { border:0; padding:0 0 .3vw; color:var(--fluix); font-weight:600; }
#cuaTv b { display:block; font-size:1.25vw; }
#cuaTv span { color:var(--fluix); display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
#mandos { display:grid; grid-template-columns:1fr 1fr; gap:.6vw; }
#bRondaFora[hidden] + #bSurt { grid-column:span 2; }
#mandos button { padding:.6vw; font-size:.95vw; min-height:0; }
</style>
</head>
<body>

<?php if ($vista === 'greu'): ?>
<main class="pagina"><h1>No es pot engegar</h1><p><?= htmlspecialchars($greu) ?></p></main>

<?php elseif ($vista === 'instala'): ?>
<main class="pagina">
  <h1>Prepara el karaoke</h1>
  <form id="fInstala">
    <div class="camp"><label for="pas">Contrasenya d'amfitrió</label>
      <input id="pas" type="password" autocomplete="new-password" required minlength="4">
      <p class="nota">Per obrir la pantalla de la tele i manar sobre la cua. Els convidats no la necessiten.</p></div>
    <div class="camp"><label for="clau">Clau de YouTube (opcional)</label>
      <input id="clau" autocomplete="off" spellcheck="false">
      <p class="nota">Activa el cercador. Sense clau, es demanen cançons enganxant l'enllaç. La pots afegir més tard.</p></div>
    <button>Comença</button>
  </form>
</main>

<?php elseif ($vista === 'entra'): ?>
<main class="pagina">
  <h1>Karaoke</h1>
  <p style="margin-bottom:18px">Si vens a cantar, escaneja el QR de la tele. Si ets l'amfitrió, entra aquí.</p>
  <form id="fEntra">
    <div class="camp"><label for="pas">Contrasenya d'amfitrió</label><input id="pas" type="password" autocomplete="current-password" required></div>
    <button>Entra</button>
  </form>
</main>

<?php elseif ($vista === 'inici'): ?>
<main class="pagina">
  <h1>Karaoke</h1>
  <p style="margin-bottom:18px">Obre la pantalla de la tele a l'ordinador que hi tinguis connectat. Des del mòbil pots demanar cançons i manar sobre la cua.</p>
  <p class="fila"><a class="boto" href="?tv"><?= $d['ara'] || $d['cua'] || $d['fetes'] || !empty($d['joc']['ronda']) ? 'Continua la partida' : 'Pantalla de la tele' ?></a> <a class="boto suau" href="?s=<?= htmlspecialchars($d['codi']) ?>">Mòbil</a></p>
  <h2>Clau de YouTube</h2>
  <form id="fClau"><div class="fila"><input id="clau" aria-label="Clau de YouTube" autocomplete="off" spellcheck="false" placeholder="<?= $d['clau'] !== '' ? 'Ja n\'hi ha una. Escriu per canviar-la' : 'Enganxa la clau' ?>" required><button>Desa</button></div></form>
  <h2>Començar de nou</h2>
  <p class="nota" style="margin-bottom:10px">Ara hi ha preparat: <b><?= en_joc($d) ? 'partida de 5 rondes' : 'karaoke lliure' ?></b>. Si comences de nou, s'esborren jugadors, cançons i vots, i canvia el QR.</p>
  <p class="fila"><button id="bNova">Partida nova</button> <button class="suau" id="bLliure">Karaoke lliure</button></p>
</main>

<?php elseif ($vista === 'mobil'): ?>
<main class="pagina" id="pEntrada" hidden>
  <h1>Entra al karaoke</h1>
  <form id="fJuga">
    <div class="camp"><label for="nom">El teu nom</label><input id="nom" maxlength="30" autocomplete="off" enterkeyhint="go" required>
      <p class="nota" style="margin-top:6px">Sortirà a la tele i a la classificació.</p></div>
    <div class="camp"><label id="lAv">El teu avatar</label><div id="avatars" role="group" aria-labelledby="lAv"></div></div>
    <div class="fila"><button>Entra</button><button type="button" class="suau" id="bTorna" hidden>Torna</button></div>
  </form>
  <div id="sDins" hidden><h2>Ja hi són</h2><p id="dins"></p></div>
</main>
<main class="pagina" id="pJoc" hidden>
  <section id="sFase" class="ara" style="margin-bottom:26px" hidden><b id="fTit"></b><p id="fTxt"></p><button type="button" id="bRonda" style="width:100%;margin-top:12px" hidden></button></section>
  <section id="sTria" style="margin-bottom:26px" hidden><h2 id="tTit" style="margin-top:0"></h2><div id="tOpc"></div></section>
  <section id="sMaq" style="margin-bottom:26px" hidden><h2 id="mTit" style="margin-top:0">Et toca!</h2>
    <div class="ara"><p id="mTxt"></p>
      <div id="mNivell" hidden><div></div></div>
      <ul id="mDet" class="llista" hidden></ul>
      <button id="bMaq" style="width:100%;margin-top:12px">Puntua'm amb el mòbil</button></div></section>
  <section id="sAra" style="margin-bottom:26px" hidden><h2 style="margin-top:0">Ara canta</h2>
    <div class="ara"><div class="gran" id="araQui"></div><div id="araTitol"></div>
      <div id="vots">
        <div class="fila vot"><button type="button" class="suau" id="vMenys" aria-label="Baixa una dècima">−</button><output class="gran" id="vNum" for="vBarra"></output><button type="button" class="suau" id="vMes" aria-label="Puja una dècima">+</button></div>
        <input type="range" id="vBarra" min="1" max="10" step="0.1" value="5" aria-label="Nota d'1 a 10">
        <button type="button" id="bVota" style="width:100%">Vota</button></div>
      <button class="suau" id="bSalta" style="width:100%;margin-top:12px" hidden>Salta aquesta cançó</button></div></section>
  <h1 id="hTria">Què vols cantar?</h1>
  <p style="margin:-8px 0 16px"><span id="joAv" style="font-size:26px;vertical-align:-3px"></span> <b id="joNom"></b> <button type="button" id="bNom" style="background:none;color:var(--groc);padding:8px;min-height:44px">Canvia nom o avatar</button></p>
  <ul class="llista" id="ranures" style="margin-bottom:18px" hidden></ul>
  <div class="camp" id="cQui"><label for="qui">Qui canta aquesta cançó</label><input id="qui" maxlength="30" autocomplete="off">
    <p class="nota" style="margin-top:6px">Si canteu en grup, posa-hi tots els noms. El grup tindrà nota pròpia.</p></div>
  <form id="fCerca">
    <label for="q" id="lq">Cançó o artista</label>
    <div class="fila"><input id="q" autocomplete="off" enterkeyhint="search"><button id="bCerca">Busca</button></div>
    <p class="nota" id="ajuda" style="margin-top:6px">També pots enganxar un enllaç de YouTube.</p>
  </form>
  <ul class="llista" id="resultats"></ul>
  <section id="sComodi" class="ara" style="margin:22px 0" hidden><b>🃏 Comodí</b><p id="kTxt"></p><button type="button" class="suau" id="bComodi" style="width:100%;margin-top:10px"></button></section>
  <h2 id="hCua">Cua</h2>
  <ul class="llista" id="cua"></ul>
  <p class="nota" id="cuaBuida">Encara no hi ha ningú. Comences tu?</p>
  <section id="sOrella" hidden><h2>Mòbil fix davant l'altaveu</h2>
    <p class="nota" id="oTxt" style="margin-bottom:10px"></p><button type="button" class="suau" id="bOrella"></button></section>
  <section id="sClas" hidden><h2>Classificació</h2><ol class="llista" id="clas"></ol></section>
</main>

<?php else: ?>
<main class="tv">
  <div id="escena"><div id="video"><div id="yt"></div></div>
    <div id="banda" hidden></div>
    <div id="cartell"><div class="sobre" id="cSobre"></div><div id="cAv"></div><div class="gran" id="cGran">Karaoke</div><ol id="cClas" hidden></ol><div id="cExtra" hidden></div><div class="sota" id="cSota">Prem per activar el so i la reproducció automàtica</div><button id="bComenca">Comença</button></div>
  </div>
  <aside id="lateral">
    <div id="entrada"><div id="qr"></div><div class="crida">Escaneja i demana cançó<span id="compte" hidden></span></div></div>
    <div id="ronda" hidden></div>
    <ol id="jugadors"></ol>
    <ol id="cuaTv"></ol>
    <div id="mandos"><button class="suau" id="bPausa">Pausa</button><button class="suau" id="bSalta">Salta</button><button class="suau" id="bAltre">Un altre vídeo</button><button class="suau" id="bPle">Pantalla gran</button><button class="suau" id="bRondaFora" hidden>Salta la ronda</button><button class="suau" id="bSurt">Surt</button></div>
  </aside>
</main>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<?php endif ?>

<div id="avis" role="status" hidden></div>

<script>
const $ = id => document.getElementById(id);
const VISTA = <?= $js($vista) ?>, CODI = <?= $js($s) ?>, ENLLAC = <?= $js($enllac) ?>;
const mem = { get(k){ try { return localStorage.getItem(k) || ''; } catch(e){ return ''; } }, set(k,v){ try { localStorage.setItem(k,v); } catch(e){} } };
let mobil = mem.get('karaoke-mobil');
if (!mobil) { mobil = Array.from(crypto.getRandomValues(new Uint8Array(12)), b => b.toString(16).padStart(2,'0')).join(''); mem.set('karaoke-mobil', mobil); }

let tAvis;
function avis(t) { $('avis').textContent = t; $('avis').hidden = false; clearTimeout(tAvis); tAvis = setTimeout(() => $('avis').hidden = true, 4000); }
async function api(accio, dades = {}) {
  let r;
  try {
    r = await (await fetch('?api=' + accio, { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({ s:CODI, mobil, ...dades }) })).json();
  } catch (e) { throw new Error('No hi ha connexió amb el servidor.'); }
  if (r.error) throw new Error(r.error);
  return r;
}
function el(tag, props = {}, ...fills) { const e = Object.assign(document.createElement(tag), props); e.append(...fills); return e; }
const llistaJug = e => e.jugadors.map((n, i) => e.avatars[i] + '\u00a0' + n).join('  ');
const nota = n => Number(n).toFixed(1).replace('.', ',');
function formulari(id, f) { const x = $(id); if (x) x.onsubmit = async ev => { ev.preventDefault(); try { await f(); } catch (e) { avis(e.message); } }; }

formulari('fInstala', async () => { await api('instala', { pas:$('pas').value, clau:$('clau').value }); location.reload(); });
formulari('fEntra', async () => { await api('entra', { pas:$('pas').value }); location.reload(); });
formulari('fClau', async () => { await api('clau', { clau:$('clau').value }); $('clau').value = ''; avis('Clau desada.'); });
for (const [b, lliure] of [['bNova', false], ['bLliure', true]]) if ($(b)) $(b).onclick = async () => {
  if (!confirm('Vols esborrar els jugadors, les cançons i els vots?')) return;
  try { await api('festanova', { lliure }); location.reload(); } catch (e) { avis(e.message); }
};

/* ---------- Anàlisi de la veu (tot passa dins del mòbil) ---------- */
/** To fonamental d'un tros de so: { hz, clar, rms }. hz = 0 si no n'hi ha cap de clar. */
function to(b, freq) {
  const n = b.length; let e = 0;
  for (let i = 0; i < n; i++) e += b[i] * b[i];
  const rms = Math.sqrt(e / n);
  if (rms < 0.002) return { hz:0, clar:0, rms };
  const min = Math.floor(freq / 900), max = Math.min(Math.ceil(freq / 75), n >> 1), c = new Float32Array(max + 2);
  let millor = 0;
  for (let t = min - 1; t <= max + 1; t++) {
    let ac = 0, m = 0;
    for (let i = 0; i < n - t; i++) { ac += b[i] * b[i + t]; m += b[i] * b[i] + b[i + t] * b[i + t]; }
    c[t] = m ? 2 * ac / m : 0;
  }
  const pics = [];
  for (let t = min; t <= max; t++) if (c[t] > 0 && c[t] >= c[t - 1] && c[t] > c[t + 1]) { pics.push(t); if (c[t] > millor) millor = c[t]; }
  const t = pics.find(x => c[x] >= 0.9 * millor);
  if (!t || millor < 0.8) return { hz:0, clar:millor, rms };
  const d = c[t - 1] - 2 * c[t] + c[t + 1], fi = d ? (c[t - 1] - c[t + 1]) / (2 * d) : 0;
  return { hz:freq / (t + fi), clar:millor, rms };
}
/** Nota d'1 a 10 a partir de les mostres [{ rms, cents|null }], una cada PAS segons. null si gairebé no s'ha sentit cantar. */
const PAS = 0.05;
function puntua(m) {
  if (m.length < 200) return null;
  const entre = (x, a, b) => Math.max(0, Math.min(1, (x - a) / (b - a)));
  const quantil = (v, q) => v[Math.floor((v.length - 1) * q)];
  // La veu, a prop del mòbil, és molt més forta que la música de fons: ens quedem només amb la part forta.
  const r = m.map(x => x.rms).sort((a, b) => a - b), fons = Math.max(quantil(r, .15), .001), fort = quantil(r, .95);
  if (fort < .01 || fort / fons < 2) return null;
  const tall = Math.sqrt(fons * fort), notes = [];
  let ara = [];
  const tanca = () => { if (ara.length >= 4) { const o = [...ara].sort((a, b) => a - b), c = quantil(o, .5); notes.push({ c, n:ara.length, var:Math.sqrt(ara.reduce((s, x) => s + (x - c) ** 2, 0) / ara.length) }); } ara = []; };
  for (const x of m) {
    if (x.cents === null || x.rms < tall) { tanca(); continue; }
    if (ara.length && Math.abs(x.cents - ara[ara.length - 1]) > 70) tanca();
    ara.push(x.cents);
  }
  tanca();
  const total = notes.reduce((s, x) => s + x.n, 0);
  if (total * PAS < 6) return null;
  // Afinació: les notes han de caure totes a la mateixa graella de semitons, sigui quin sigui el to del vídeo.
  let cx = 0, sx = 0, v = 0;
  for (const x of notes) { const a = x.c / 100 * 2 * Math.PI; cx += x.n * Math.cos(a); sx += x.n * Math.sin(a); v += x.n * Math.min(x.var, 80); }
  const afi = entre(Math.hypot(cx, sx) / total, .05, .6), est = 1 - entre(v / total, 15, 55);
  const con = entre(total / m.length, .05, .3);
  const alt = notes.map(x => x.c).sort((a, b) => a - b), exp = entre(quantil(alt, .9) - quantil(alt, .1), 100, 900);
  const t = .4 * afi + .2 * est + .25 * con + .15 * exp;
  return { nota:Math.round((1 + 9 * Math.pow(t, .8)) * 10) / 10, det:[['Afinació', afi], ['Estabilitat', est], ['Constància', con], ['Expressió', exp]] };
}

/* ---------- Mòbil ---------- */
if (VISTA === 'mobil') {
  let estat = null, dibuixat = '';
  let canviant = false, tria = mem.get('karaoke-av');
  const AVATARS = <?= $js(AVATARS) ?>;
  const pintaAvatars = () => {
    let agafats = estat.avatars.filter((a, i) => estat.jugadors[i] !== estat.jo);
    if (AVATARS.every(a => agafats.includes(a))) agafats = [];
    const lliures = AVATARS.filter(a => !agafats.includes(a));
    if (!lliures.includes(tria)) tria = lliures[Math.floor(Math.random() * lliures.length)];
    $('avatars').replaceChildren(...AVATARS.map(a => {
      const b = el('button', { type:'button', textContent:a, disabled:agafats.includes(a), onclick:() => { tria = a; for (const x of $('avatars').children) x.setAttribute('aria-pressed', x === b); } });
      b.setAttribute('aria-pressed', a === tria); return b;
    }));
  };
  $('nom').value = mem.get('karaoke-qui');
  const pagina = () => { const joc = !!(estat && estat.jo) && !canviant; $('pJoc').hidden = !joc; $('pEntrada').hidden = joc; $('bTorna').hidden = !canviant; };
  $('bNom').onclick = () => { canviant = true; $('nom').value = estat.jo; tria = estat.joAv || tria; pintaAvatars(); pagina(); $('nom').focus(); };
  $('bTorna').onclick = () => { canviant = false; pagina(); };
  formulari('fJuga', async () => {
    const e = await api('juga', { nom:$('nom').value, av:tria });
    canviant = false; mem.set('karaoke-av', e.joAv); mem.set('karaoke-qui', e.jo); pinta(e); scrollTo(0, 0);
  });

  const pinta = e => {
    const jo = estat ? estat.jo : '';
    estat = e;
    if (e.jo !== jo && (!$('qui').value || $('qui').value === jo)) $('qui').value = e.jo;
    pagina(); pintaMaq();
    if (JSON.stringify(e) === dibuixat) return; // no redibuixis sota el dit
    dibuixat = JSON.stringify(e);
    pintaJoc(e);
    $('lq').textContent = e.cerca ? 'Cançó o artista' : 'Enllaç de YouTube';
    $('ajuda').textContent = e.cerca ? 'També pots enganxar un enllaç de YouTube.' : 'Busca la versió karaoke a YouTube, copia l\'enllaç i enganxa\'l aquí.';
    $('bCerca').textContent = e.cerca ? 'Busca' : 'Mira';
    if (!e.jo || canviant) pintaAvatars();
    $('joNom').textContent = e.jo; $('joAv').textContent = e.joAv;
    $('sDins').hidden = !e.jugadors.length; $('dins').textContent = llistaJug(e);
    $('sClas').hidden = !e.classificacio.length;
    $('clas').replaceChildren(...e.classificacio.map((x, i) => el('li', {},
      el('div', { className:'txt' }, el('b', { textContent:(i + 1) + '. ' + x.av + ' ' + x.qui }), el('span', { textContent:(x.n === 1 ? '1 cançó' : x.n + ' cançons') + (e.joc ? '' : ', nota mitjana') })),
      el('div', { className:'punts', textContent:nota(x.nota) }))));
    $('sAra').hidden = !e.ara || !e.ara.id;
    if (e.ara) {
      $('araQui').textContent = e.ara.av + ' ' + e.ara.qui; $('araTitol').textContent = e.ara.titol;
      $('bSalta').hidden = !e.amfitrio;
      $('vots').hidden = e.ara.meva;
      pintaVot();
    }
    $('cuaBuida').hidden = e.cua.length > 0 || !!(e.joc && e.joc.fase !== 'canta');
    $('cua').replaceChildren(...e.cua.map((x, i) => {
      const li = el('li', {}, el('div', { className:'txt' }, el('b', { textContent:(i+1) + '. ' + x.av + ' ' + x.qui }), el('span', { textContent:x.titol })));
      if (e.joc) return li;
      if (e.amfitrio && i > 0) { li.append(el('button', { className:'suau', textContent:'Primer', onclick:() => fes('puja', { qid:x.qid }) })); }
      if (e.amfitrio || x.meva) li.append(el('button', { className:'suau', textContent:'Treu', onclick:() => fes('treu', { qid:x.qid }) }));
      return li;
    }));
  };
  /* Partida de 5 rondes */
  let ranura = 0, triaVista = '';
  const desti = () => { // per a què serveix ara el cercador
    const j = estat.joc, a = estat.ara;
    if (a && a.falla && a.meva) return 'ara';
    if (j.obertes.some(o => o.r === ranura)) return ranura;
    const b = j.obertes.find(o => !o.titol); return b ? b.r : 0;
  };
  function pintaJoc(e) {
    const j = e.joc, a = e.ara;
    $('cQui').hidden = !!j; $('ranures').hidden = !j || !j.obertes.length;
    if (!j) { for (const x of ['sFase', 'sTria', 'sComodi']) $(x).hidden = true; $('fCerca').hidden = false; $('hTria').hidden = false; $('hTria').textContent = 'Què vols cantar?'; $('hCua').textContent = 'Cua'; $('hCua').hidden = $('cua').hidden = false; return; }
    const s = j.seguent, d = desti();
    $('sFase').hidden = j.fase === 'canta' && j.jugo;
    $('fTit').textContent = j.fase === 'final' ? 'Partida acabada!' : !j.jugo ? 'Ets el públic' : j.fase === 'sala' ? 'Sala d\'espera' : s ? 'Ronda ' + s.n + ': ' + s.nom : '';
    $('fTxt').textContent = j.fase === 'final' ? 'Mireu la tele: hi ha premis.' : !j.jugo ? 'La partida ja ha començat, però pots votar totes les cançons.'
      : j.falten.length ? (j.falten.length === 1 ? 'Falta que triï cançó: ' : 'Falten per triar cançó: ') + j.falten.join(', ') + '.' : j.fase === 'sala' ? 'Tothom té cançó. Quan hi sigueu tots, l\'amfitrió pot començar.' : s ? s.text : '';
    $('bRonda').hidden = !e.amfitrio || !s;
    if (s) { $('bRonda').textContent = s.n === 1 ? 'Comença la partida' : 'Comença la ronda ' + s.n; $('bRonda').disabled = s.n === 1 && (j.falten.length > 0 || j.jugadors.length < 2); }

    const tria = a && !a.id && !a.falla;
    $('sTria').hidden = !tria;
    if (tria) {
      $('tTit').textContent = !a.potTriar ? (a.meva ? 'Els rivals et trien la cançó…' : a.qui + ' tria cançó') : a.meva ? 'Quina canteu?' : 'Què ha de cantar ' + a.qui + '?';
      if (a.meva && a.ronda !== 3) $('tTit').textContent = a.potTriar ? 'Quina cantes?' : 'Els rivals et trien la cançó…';
      $('tOpc').replaceChildren(...a.opcions.map((o, i) => {
        const b = el('button', { type:'button', textContent:o.t, disabled:!a.potTriar, onclick:() => fes('opcio', { qid:a.qid, o:i }) });
        b.setAttribute('aria-pressed', i === a.meva_tria); return b;
      }));
      if (triaVista !== a.qid) { triaVista = a.qid; if (a.potTriar) setTimeout(() => scrollTo(0, 0), 50); }
    }
    $('sComodi').hidden = !j.jugo || j.fase === 'final' || (!j.comodi && !j.potComodi);
    $('bComodi').hidden = !j.potComodi;
    $('kTxt').textContent = j.comodi ? 'Jugat a la ronda ' + j.comodi + ': els teus punts d\'aquella ronda valen el doble.' : 'Dobla els punts d\'una actuació teva. Només el pots fer servir un cop, i no a la final.';
    $('bComodi').textContent = 'Juga\'l a la ronda ' + j.potComodi;

    $('ranures').replaceChildren(...j.obertes.map(o => el('li', {},
      el('div', { className:'txt' }, el('b', { textContent:'Ronda ' + o.r + ': ' + o.nom }), el('span', { textContent:o.titol || 'Encara no has triat cançó' })),
      ...(o.r === d ? [] : [el('button', { type:'button', className:'suau', textContent:o.titol ? 'Canvia' : 'Tria', onclick:() => { ranura = o.r; dibuixat = ''; pinta(estat); $('q').focus(); } })]))));
    $('fCerca').hidden = $('hTria').hidden = !d;
    $('hTria').textContent = d === 'ara' ? 'Busca «' + a.titol + '»' : d ? 'Tria cançó per a la ronda ' + d : '';
    $('hCua').textContent = 'Després'; $('hCua').hidden = $('cua').hidden = j.fase !== 'canta';
    $('cuaBuida').textContent = 'No queda ningú en aquesta ronda.';
  }
  $('bRonda').onclick = () => estat.joc.seguent && fes('ronda', { n:estat.joc.seguent.n });
  $('bComodi').onclick = () => { if (confirm('Vols jugar el comodí a la ronda ' + estat.joc.potComodi + '? No es pot desfer.')) fes('comodi', {}); };

  /* Vot d'1 a 10: la barra només es recol·loca quan canvia la cançó, no mentre l'arrossegues */
  let votQid = '';
  const mostraVot = () => {
    $('vNum').textContent = nota($('vBarra').value);
    const meu = estat && estat.ara ? estat.ara.meuVot : 0;
    $('bVota').disabled = !!meu && Number($('vBarra').value) === meu;
    $('bVota').textContent = !meu ? 'Vota' : $('bVota').disabled ? 'Has votat un ' + nota(meu) : 'Canvia el vot';
  };
  const pintaVot = () => {
    if (estat.ara.qid !== votQid) { votQid = estat.ara.qid; $('vBarra').value = estat.ara.meuVot || 5; }
    mostraVot();
  };
  const mouVot = x => { $('vBarra').value = (Number($('vBarra').value) + x).toFixed(1); mostraVot(); };
  $('vBarra').oninput = mostraVot;
  $('vMenys').onclick = () => mouVot(-.1);
  $('vMes').onclick = () => mouVot(.1);
  $('bVota').onclick = () => estat && estat.ara && fes('vota', { qid:estat.ara.qid, vot:Number($('vBarra').value) });

  /* Puntuació amb un mòbil: el de qui canta o, si n'hi ha, el fix davant l'altaveu */
  let mic = null, obrint = false, sempre = false, sessio = null, resultat = null, votVist = '';
  const enSocJo = () => !!estat && (estat.orella ? estat.soc : !!(estat.ara && estat.ara.puntua));
  function tancaMic() {
    if (!mic) return;
    clearInterval(mic.t1); clearInterval(mic.t2);
    mic.flux.getTracks().forEach(t => { t.onended = null; t.stop(); }); mic.ctx.close().catch(() => {});
    if (mic.llum) mic.llum.release().catch(() => {});
    mic = null;
  }
  const encen = async () => { // manté la pantalla encesa
    try { const l = await navigator.wakeLock.request('screen'); if (mic) mic.llum = l; else l.release(); } catch (e) {}
  };
  async function obreMic() {
    if (mic) return true;
    if (obrint) return false;
    if (!navigator.mediaDevices || !window.isSecureContext) { avis('Aquest navegador no deixa fer servir el micro. Obre l\'enllaç amb Chrome o Safari.'); return false; }
    obrint = true; $('bMaq').disabled = true;
    let flux;
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      ctx.resume();
      flux = await navigator.mediaDevices.getUserMedia({ audio:{ echoCancellation:false, noiseSuppression:false, autoGainControl:false } });
      ctx.resume();
      const an = ctx.createAnalyser(), buf = new Float32Array(2048);
      an.fftSize = 2048; ctx.createMediaStreamSource(flux).connect(an);
      mic = { ctx, flux }; sempre = true;
      flux.getTracks()[0].onended = () => { tancaMic(); pintaMaq(); };
      mic.t1 = setInterval(() => {
        an.getFloatTimeDomainData(buf);
        const x = to(buf, ctx.sampleRate);
        $('mNivell').firstElementChild.style.transform = 'scaleX(' + Math.min(1, x.rms * 6) + ')';
        if (sessio) sessio.mostres.push({ rms:x.rms, cents:x.hz ? 1200 * Math.log2(x.hz / 440) : null });
      }, PAS * 1000);
      mic.t2 = setInterval(() => {
        const o = sessio, p = o && puntua(o.mostres); if (!p) return;
        o.res = p; api('maquina', { qid:o.qid, nota:p.nota, afi:p.det[0][1], det:p.det.map(x => x[1]) }).catch(() => {});
      }, 4000);
      encen();
      return true;
    } catch (e) {
      if (flux) flux.getTracks().forEach(t => t.stop());
      sempre = false;
      avis(e.name === 'NotAllowedError' ? 'El micro està bloquejat. Dona-hi permís a la configuració del navegador.' : 'No s\'ha pogut obrir el micro.');
      return false;
    } finally { obrint = false; $('bMaq').disabled = false; }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && mic) { mic.ctx.resume(); encen(); } });

  function pintaMaq() {
    if (!estat) return;
    const a = estat.ara, jo = enSocJo(), canta = jo && !!a && !!a.id && !a.fi;
    if (sessio && (!canta || a.qid !== sessio.qid)) { resultat = { ...(sessio.res || {}), qui:sessio.qui }; sessio = null; }
    if (canta && !sessio) {
      resultat = null;
      if (mic) sessio = { qid:a.qid, qui:a.qui, ini:a.ini, mostres:[] };
      else if (sempre) obreMic().then(ok => { if (ok) pintaMaq(); });
    }
    if (sessio && a.ini && !sessio.ini) { sessio.ini = true; sessio.mostres = []; } // fora el que s'ha sentit abans de la cançó
    if (mic && !estat.soc && !canta) tancaMic();

    const res = estat.faltaOr && estat.soc ? null : resultat;
    $('sMaq').hidden = !(canta || estat.soc || res);
    $('bMaq').hidden = !!mic || !(canta || estat.soc);
    $('bMaq').textContent = estat.soc ? 'Activa el micro' : 'Puntua\'m amb el mòbil';
    $('mNivell').hidden = !mic;
    $('mDet').hidden = !(res && res.nota);
    if (canta || (estat.soc && !res)) {
      $('mTit').textContent = estat.soc ? (canta && mic ? 'Escoltant ' + a.qui : 'Mòbil fix') : 'Et toca!';
      $('mTxt').textContent = !mic ? (estat.soc ? 'El micro està apagat. Activa\'l per puntuar les cançons.' : 'Si vols que l\'app et posi nota, activa el micro i aguanta el mòbil a prop de la boca mentre cantes. No es grava res.')
        : estat.soc ? (canta ? 'Deixa\'m davant l\'altaveu de la veu fins que acabi la cançó.' : estat.faltaOr ? 'Vota la cançó aquí sota i torna\'m a deixar davant l\'altaveu.' : 'A punt. Deixa\'m davant l\'altaveu de la veu, endollat i amb la pantalla encesa.')
        : 'T\'escolto. Aguanta el mòbil a prop de la boca i no bloquegis la pantalla.';
    } else if (res) {
      $('mTit').textContent = 'La màquina diu';
      $('mTxt').textContent = resultat.nota ? resultat.qui + ': ' + nota(resultat.nota) : 'No he sentit prou ' + resultat.qui + ' per posar-hi nota. Acosta més el mòbil la propera vegada.';
      if (resultat.nota) $('mDet').replaceChildren(...resultat.det.map(([n, x]) => el('li', {}, el('span', { textContent:n }), el('b', { textContent:Math.round(x * 100) + '%' }))));
    }
    $('sOrella').hidden = !estat.amfitrio && !estat.soc;
    $('bOrella').textContent = estat.soc ? 'Deixa de fer servir aquest mòbil' : 'Fes servir aquest mòbil';
    $('oTxt').textContent = estat.soc ? 'Aquest mòbil puntua totes les cançons.' : estat.orella ? 'Ara ho fa un altre mòbil. Si actives aquest, el substituirà.' : 'Es queda davant l\'altaveu dels micros i puntua tothom, cançó rere cançó.';
    if (estat.soc && estat.faltaOr && a.qid !== votVist) { votVist = a.qid; setTimeout(() => $('sAra').scrollIntoView({ block:'center' }), 50); }
  }
  $('bMaq').onclick = async () => { if (await obreMic()) pintaMaq(); };
  $('bOrella').onclick = async () => {
    if (estat.soc) { sempre = false; return fes('orella', { on:false }); }
    if (await obreMic() && await fes('orella', { on:true })) scrollTo(0, 0);
  };

  const fes = async (a, d) => { try { pinta(await api(a, d)); return true; } catch (e) { avis(e.message); return false; } };
  $('bSalta').onclick = () => estat && estat.ara && fes('seguent', { de:estat.ara.qid });

  formulari('fCerca', async () => {
    const q = $('q').value.trim(); if (!q) return;
    const link = /youtu\.?be/i.test(q);
    $('bCerca').disabled = true;
    try {
      const { r } = link || (estat && !estat.cerca) ? await api('enllac', { url:q }) : await api('cerca', { q });
      if (!r.length) avis('No he trobat res. Prova-ho amb altres paraules.');
      $('q').blur();
      $('resultats').replaceChildren(...r.map(v => el('li', {},
        el('img', { src:'https://i.ytimg.com/vi/' + v.id + '/mqdefault.jpg', alt:'', loading:'lazy' }),
        el('div', { className:'txt' }, el('b', { textContent:v.titol }), el('span', { textContent:v.canal + (v.likes != null ? '  ·  👍\u00a0' + new Intl.NumberFormat('ca', { notation:'compact' }).format(v.likes) : '') })),
        el('button', { textContent: estat.joc ? 'Tria' : 'Canta', onclick: async ev => {
          if (estat.joc) {
            const b = ev.currentTarget, d = desti(); b.disabled = true;
            if (d && await fes(d === 'ara' ? 'canco_ara' : 'tria_canco', { id:v.id, titol:v.titol, r:d, qid:estat.ara ? estat.ara.qid : '' })) { ranura = 0; $('resultats').replaceChildren(); $('q').value = ''; dibuixat = ''; pinta(estat); avis('Cançó triada!'); }
            b.disabled = false; return;
          }
          if (!$('qui').value.trim()) { $('qui').focus(); return avis('Primer escriu qui canta.'); }
          const b = ev.currentTarget; b.disabled = true;
          if (await fes('demana', { id:v.id, titol:v.titol, qui:$('qui').value })) { $('resultats').replaceChildren(); $('q').value = ''; $('qui').value = estat.jo; avis('Ja ets a la cua!'); }
          b.disabled = false;
        } }))));
    } finally { $('bCerca').disabled = false; }
  });
  const volta = async () => { if (!document.hidden) { try { pinta(await api('estat')); } catch (e) { avis(e.message); } } setTimeout(volta, estat && estat.soc ? 1500 : 3000); };
  volta();
}

/* ---------- Tele ---------- */
if (VISTA === 'tv') {
  let codiQr = '';
  const pintaQr = codi => { if (codi === codiQr) return; codiQr = codi; const url = ENLLAC.split('?')[0] + '?s=' + codi;
  try { const q = qrcode(0, 'M'); q.addData(url); q.make(); $('qr').innerHTML = q.createSvgTag({ cellSize:4, margin:2, scalable:true }); }
  catch (e) { $('qr').textContent = url; $('qr').style.cssText = 'color:#000;overflow-wrap:anywhere'; } };

  /* Focs artificials darrere dels cartells */
  [['6%', '10%', '#ffd23f', 0], ['68%', '6%', '#ff5c9a', 1.4], ['2%', '58%', '#4fd8e8', 2.6], ['72%', '56%', '#7be495', 3.5]].forEach(([x, y, c, t]) => {
    let raigs = '';
    for (let i = 0; i < 16; i++) { const a = i * Math.PI / 8, l = i % 2 ? 78 : 94; raigs += '<path d="M' + [30, l].map(k => (100 + k * Math.cos(a)).toFixed(1) + ' ' + (100 + k * Math.sin(a)).toFixed(1)).join('L') + '"/><circle cx="' + (100 + l * Math.cos(a)).toFixed(1) + '" cy="' + (100 + l * Math.sin(a)).toFixed(1) + '" r="3.5"/>'; }
    $('cartell').insertAdjacentHTML('afterbegin', '<svg class="foc" aria-hidden="true" viewBox="0 0 200 200" style="left:' + x + ';top:' + y + ';animation-delay:' + t + 's" stroke="' + c + '" fill="' + c + '" stroke-width="3" stroke-linecap="round">' + raigs + '</svg>');
  });
  /* El 31 de desembre, compte enrere; fins a Reis, felicitació */
  const capDAny = () => {
    const ara = new Date(), m = ara.getMonth(), dia = ara.getDate(), seg = Math.ceil((new Date(ara.getFullYear() + 1, 0, 1) - ara) / 1000);
    const vigilia = m === 11 && dia === 31, festa = m === 0 && dia <= 6;
    $('compte').hidden = !vigilia && !festa;
    if (vigilia) $('compte').textContent = [seg / 3600, seg / 60 % 60, seg % 60].map((x, i) => String(Math.floor(x)).padStart(i ? 2 : 1, '0')).join(':') + ' per al ' + (ara.getFullYear() + 1);
    if (festa) $('compte').textContent = 'Bon any ' + ara.getFullYear() + '! 🎉';
  };
  capDAny(); setInterval(capDAny, 1000);

  let yt = null, estat = null, fase = 'parat', qid = '', rellotge, ocupat = false, torn = 0;
  // fases: parat (abans de començar) · espera · intro · canta · nota
  const cartell = (sobre, gran, sota, av = '') => { $('cAv').textContent = av; $('cAv').hidden = !av; $('cSobre').textContent = sobre; $('cGran').textContent = gran; $('cSota').textContent = sota; $('cClas').hidden = true; $('cExtra').hidden = true; $('cartell').className = ''; $('cartell').hidden = false; };
  const cartellClas = sota => {
    cartell('', 'Classificació', sota);
    $('cartell').className = 'clas'; $('cClas').hidden = false;
    $('cClas').replaceChildren(...estat.classificacio.slice(0, 6).map((x, i) => el('li', {}, el('span', { textContent:i + 1 }), el('b', { textContent:x.av + ' ' + x.qui }), el('i', { textContent:nota(x.nota) }))));
  };
  const extra = (...fills) => { $('cExtra').replaceChildren(...fills); $('cExtra').hidden = false; };
  const compte = (n, cada, fi) => { clearInterval(rellotge); cada(n); rellotge = setInterval(() => { if (--n <= 0) { clearInterval(rellotge); fi(); } else cada(n); }, 1000); };

  let tic, segon = false, sona = false, tocat = 0, marca = 0;
  /* YouTube pot donar uns instants el temps del vídeo anterior: comptem nosaltres mentre sona */
  function posa(id) { sona = false; tocat = 0; marca = performance.now(); yt.setVolume(100); yt.loadVideoById(id); }
  function banda(t, nou) { $('banda').textContent = t; $('banda').hidden = !t; $('banda').className = nou ? 'nou' : ''; }
  function para() { clearInterval(tic); banda(''); if (yt) yt.stopVideo(); }
  function intro(a) {
    fase = 'intro'; qid = a.qid; para(); $('bPausa').textContent = 'Pausa';
    const repte = a.reptes && a.reptes[0], lent = estat.orella && (a.ronda === 2 || a.ronda === 3);
    const sota = [a.titol, a.comodi && '🃏 Comodí de ' + a.comodi + ': punts dobles', a.ronda === 5 && 'Punts dobles', lent && 'Mòbil davant l\'altaveu!'].filter(Boolean).join('  ·  ');
    compte(repte ? 14 : lent ? 14 : 8, n => {
      cartell('Al micro! Comença en ' + n, a.qui, sota, repte ? '' : a.av);
      if (repte) { $('cartell').className = 'dens'; extra(el('div', { className:'repte', textContent:repte })); }
    }, () => {
      fase = 'canta'; segon = false; $('cartell').hidden = true; banda(repte || ''); posa(a.id); api('ini', { qid:a.qid }).catch(() => {});
      if (a.tall) tic = setInterval(() => rellotgeCanco(a), 500);
    });
  }
  let canviant = false;
  async function altreVideo(error) {
    if (fase !== 'canta' || !estat.ara || canviant) return;
    const q = qid, id = estat.ara.id; let e = null;
    canviant = true; torn++;
    avis(error ? 'Aquest vídeo no es pot reproduir aquí. En provo un altre…' : 'Busco un altre vídeo…');
    try { e = await api('alternativa', { qid:q, id }); } catch (er) {}
    canviant = false;
    if (qid !== q || fase !== 'canta') return;
    if (e && e.ara && e.ara.qid === q && e.ara.id !== id) { estat = e; segon = false; if (e.ara.reptes && e.ara.reptes[0]) banda(e.ara.reptes[0]); return posa(e.ara.id); }
    if (!error) return avis('No hi ha cap altre vídeo d\'aquesta cançó.');
    fase = 'nota'; avis('No hi ha cap altre vídeo d\'aquesta cançó. Passem al següent.'); setTimeout(seguent, 3000);
  }
  /* Talla la cançó, baixant el volum al final, i canvia el repte a la meitat */
  function rellotgeCanco(a) {
    if (fase !== 'canta') return;
    const araMs = performance.now();
    if (sona) tocat += (araMs - marca) / 1000;
    marca = araMs;
    const t = tocat, queda = Math.max(0, Math.ceil(a.tall - t));
    pintaRonda(Math.floor(queda / 60) + ':' + String(queda % 60).padStart(2, '0'));
    if (a.reptes && a.reptes[1] && !segon && t >= a.tall / 2) { segon = true; banda('Canvi! ' + a.reptes[1], true); }
    if (queda <= 4) yt.setVolume(Math.max(0, queda * 22));
    if (t >= a.tall) acaba();
  }
  function pintaRonda(temps = '') {
    const j = estat.joc, r = j && j.ronda;
    $('bRondaFora').hidden = !j || j.fase !== 'canta';
    $('ronda').hidden = !r || j.fase === 'final';
    if (r) $('ronda').replaceChildren('Ronda ' + r.n + ' de 5: ' + r.nom, ...(temps ? [el('b', { textContent:temps })] : []));
  }

  async function acaba() {
    if (fase !== 'canta') return;
    fase = 'nota'; para(); pintaRonda();
    const q = qid;
    try { const e = await api('fi', { qid:q }); if (qid === q && e.ara && e.ara.qid === q) estat = e; } catch (e) {}
    if (fase !== 'nota' || qid !== q) return;
    if (!estat.falta) return revela();
    const espera = 40;
    compte(espera, n => {
      if (n < espera && !estat.falta) return revela();
      cartell('Últims vots: ' + n, (estat.falta.includes(' i ') ? 'Falten ' : 'Falta ') + estat.falta, estat.faltaOr ? 'Agafa el mòbil de davant l\'altaveu, vota i torna\'l a deixar al seu lloc' : 'Vota des del mòbil', estat.faltaAv);
      if (estat.falta.length > 14) $('cartell').className = 'dens';
    }, revela);
  }
  function revela() {
    const q = qid;
    api('revela', { qid:q }).then(e => { if (fase === 'nota' && qid === q) rep(e); }).catch(() => {});
    compte(20, n => { const a = estat.ara; if (!a) return;
      const seg = estat.cua[0] ? 'Després: ' + estat.cua[0].qui : estat.joc ? 'Fi de la ronda' : 'Vota des del mòbil';
      if (n <= 7 && estat.classificacio.length > 1) return cartellClas(seg);
      const parts = [];
      if (a.nvots) parts.push('Públic ' + nota(a.mitjana) + ' (' + a.nvots + (a.nvots === 1 ? ' vot)' : ' vots)'));
      if (a.maquina !== null) parts.push('Màquina ' + nota(a.maquina));
      if (a.ronda === 5) parts.push('Val doble: ' + nota(a.final * 2) + ' punts');
      if (a.comodi) parts.push('🃏 Doble per a ' + a.comodi);
      if (a.final !== null) {
        cartell(a.qui + (a.qui.includes(' i ') ? ' s\'emporten' : ' s\'emporta'), nota(a.final), parts.join('  ·  ') + '. ' + seg, a.av);
        if (a.det) extra(el('div', { className:'detall' }, ...['Afinació', 'Estabilitat', 'Constància', 'Expressió'].map((t, i) => {
          const b = el('i'); b.style.width = Math.max(2, a.det[i] * 100) + '%';
          return el('div', {}, el('span', { textContent:t }), el('b', { textContent:Math.round(a.det[i] * 100) + '%' }), el('u', {}, b));
        })));
      }
      else cartell('Un aplaudiment per a', a.qui, seg, a.av);
    }, seguent);
  }
  /* Tothom, de més a menys nota; si no hi caben, la llista va passant pàgina */
  function reprenOIntro(a) { // si es recarrega la tele amb la cançó ja acabada, no es repeteix
    if (a.fi) { qid = a.qid; fase = 'nota'; revela(); } else intro(a);
  }

  /* ---- Partida de 5 rondes ---- */
  let rondaVista = null, triaQid = '', mostrat = '';
  async function mana(accio, d) { torn++; try { rep(await api(accio, d)); } catch (e) { avis(e.message); } }
  function repJoc(e) {
    const j = e.joc, a = e.ara, n = j.ronda ? j.ronda.n : 0;
    if (j.fase === 'sala') { if (fase !== 'sala') { clearInterval(rellotge); para(); } fase = 'sala'; qid = ''; rondaVista = 0; return pintaSala(j); }
    if (j.fase === 'resum') {
      if (fase !== 'resum') { clearInterval(rellotge); para(); fase = 'resum'; qid = ''; mostrat = 'clas'; compte(12, () => cartellClas('Final de la ronda ' + n), () => { mostrat = 'ronda'; pintaRepos(); }); }
      else if (mostrat === 'ronda') pintaRepos();
      rondaVista = n; return;
    }
    if (j.fase === 'final') { if (fase !== 'final') { clearInterval(rellotge); para(); fase = 'final'; qid = ''; gala(); } return; }
    if (rondaVista === null) rondaVista = n;
    if (rondaVista !== n) { rondaVista = n; clearInterval(rellotge); return sorteig(e, n); }
    if (fase === 'ordre' || !a) return;
    if (!a.id) return pintaTria(a);
    if (a.qid !== qid) reprenOIntro(a);
  }
  const saltaRonda = (n, mig) => {
    const perd = mig ? ' Les notes dels que ja han cantat es mantenen; els altres no sumaran punts.' : ' Ningú no hi sumarà punts.';
    if (confirm('Vols saltar la ronda ' + n + '?' + perd)) mana('saltaronda', { n });
  };
  $('bRondaFora').onclick = () => { if (estat && estat.joc && estat.joc.fase === 'canta' && fase !== 'parat') saltaRonda(estat.joc.ronda.n, true); };
  const botoRonda = (text, n, off) => { const b = el('button', { className:'mou', textContent:text, disabled:off, onclick:() => mana('ronda', { n }) }); return b; };
  let salaVista = '';
  function pintaSala(j) {
    const k = JSON.stringify(j); if (k === salaVista && !$('cExtra').hidden) return; salaVista = k;
    const ok = j.jugadors.length > 1 && !j.falten.length;
    cartell('Partida de 5 rondes', 'Sala d\'espera', !j.jugadors.length ? 'Escaneja el QR, entra amb el teu nom i tria la primera cançó' : ok ? 'Tothom té cançó. Hi sou tots?' : j.jugadors.length < 2 ? 'Calen almenys 2 jugadors' : 'Esperant que tothom triï la primera cançó');
    $('cartell').className = 'dens';
    extra(el('div', { className:'gent' }, ...j.jugadors.map(x => {
      const b = el('button', { textContent:'✕', onclick:() => { if (confirm('Vols treure ' + x.nom + ' de la partida?')) mana('expulsa', { nom:x.nom }); } });
      b.setAttribute('aria-label', 'Treu ' + x.nom);
      return el('div', {}, x.av, el('span', { textContent:x.nom }), el('i', { textContent:x.llest ? 'A punt' : 'Triant…', className:x.llest ? 'si' : '' }), b);
    })), botoRonda('Comença la partida', 1, !ok));
  }
  function pintaRepos() {
    const j = estat.joc, s = j.seguent, k = JSON.stringify([s, j.falten]); if (k === salaVista) return; salaVista = k;
    cartell('Ronda ' + s.n + ' de 5', s.nom, j.falten.length ? 'Encara han de triar cançó: ' + j.falten.join(', ') : 'Quan estigueu a punt, comenceu');
    extra(el('p', { textContent:s.text }), el('div', {}, botoRonda(j.falten.length ? 'Comença igualment' : 'Comença la ronda', s.n, false), ' ',
      el('button', { className:'mou suau', textContent:'Salta la ronda ' + s.n, onclick:() => saltaRonda(s.n, false) }), ' ',
      el('button', { className:'mou suau', id:'bRepeteix', textContent:'Repeteix la ronda ' + j.ronda.n, onclick:() => { if (confirm('Vols repetir la ronda ' + j.ronda.n + '? S\'esborren les seves notes.')) mana('enrere', { n:j.ronda.n }); } })));
  }
  function sorteig(e, n) {
    fase = 'ordre'; qid = ''; salaVista = '';
    const ordre = [e.ara, ...e.cua].map(x => x.av + ' ' + x.qui), r = e.joc.ronda;
    const llista = v => { cartell('Ronda ' + n + ': ' + r.nom, n === 1 ? 'Sorteig de l\'ordre' : n === 3 ? 'Sorteig de grups' : 'Ordre de la ronda', ''); $('cartell').className = 'clas'; $('cClas').hidden = false;
      $('cClas').replaceChildren(...v.slice(0, 8).map((t, i) => el('li', {}, el('span', { textContent:i + 1 }), el('b', { textContent:t })))); };
    let voltes = n === 1 || n === 3 ? 22 : 0;
    clearInterval(rellotge);
    rellotge = setInterval(() => {
      if (voltes-- > 0) return llista([...ordre].sort(() => Math.random() - .5));
      compte(6, k => { llista(ordre); $('cSota').textContent = 'Comencem en ' + k; }, () => { fase = 'espera'; rep(estat); });
    }, 160);
  }
  function pintaTria(a) {
    if (a.falla) { fase = 'tria'; clearInterval(rellotge); triaQid = ''; return cartell('El cercador no respon', a.qui, 'Busca «' + a.titol + '» des del teu mòbil o enganxa\'n l\'enllaç', a.av); }
    if (triaQid === a.qid) return;
    triaQid = a.qid; fase = 'tria'; qid = ''; para();
    let tancant = false;
    const tanca = () => { if (tancant) return; tancant = true; clearInterval(rellotge); $('cSota').textContent = 'Buscant el karaoke…'; mana('tanca_tria', { qid:a.qid }); };
    compte(30, n => {
      const x = estat.ara; if (!x || x.qid !== a.qid || x.id) return;
      if (n < 29 && !x.faltenTria.length) return tanca();
      cartell(n + '', a.ronda === 2 ? 'Què canta ' + a.qui + '?' : a.qui, a.ronda === 2 ? 'Rivals, voteu des del mòbil' : 'Trieu la cançó des del mòbil');
      $('cartell').className = 'dens';
      extra(...x.opcions.map(o => el('div', { className:'opc' }, o.t, el('b', { textContent:'●'.repeat(o.n) }))));
    }, tanca);
  }
  function gala() {
    const c = estat.classificacio, medalla = ['🥇', '🥈', '🥉'], passos = [];
    for (let i = Math.min(2, c.length - 1); i > 0; i--) passos.push([6, medalla[i] + ' ' + (i === 2 ? 'Tercer lloc' : 'Segon lloc'), c[i]]);
    if (c.length) passos.push([10, '🏆 Guanya la partida', c[0]]);
    const seg = () => {
      const p = passos.shift(); if (!p) return resumFinal();
      compte(p[0], () => cartell(p[1], p[2].qui, nota(p[2].nota) + ' punts', p[2].av), seg);
      if (!passos.length) confeti();
    };
    seg();
  }
  function confeti() {
    for (let i = 0; i < 70; i++) { const p = el('i', { className:'paper' }); p.style.cssText = 'left:' + Math.random() * 100 + '%;background:' + ['#ffd23f', '#ff5c9a', '#4fd8e8', '#7be495'][i % 4] + ';animation-delay:' + -Math.random() * 5 + 's'; $('escena').append(p); p.style.zIndex = 3; }
    setTimeout(() => document.querySelectorAll('.paper').forEach(p => p.remove()), 25000);
  }
  function resumFinal() {
    document.querySelectorAll('.paper').forEach(p => p.remove());
    cartellClas('Gràcies per jugar! Per tornar-hi, prem «Surt» i «Partida nova»');
    $('cGran').textContent = 'Resultat final'; $('cartell').className = 'dens clas';
    extra(el('div', { className:'gent' }, ...estat.joc.premis.map(p => el('div', { className:'premi' }, el('span', { textContent:p.icona }), el('b', { textContent:p.nom + ': ' + p.qui }), el('small', { textContent:p.text })))));
  }
  function pintaJug() {
    const amb = estat.classificacio, tenen = new Set(amb.map(x => x.qui.toLowerCase()));
    const tots = amb.concat((estat.joc ? estat.joc.jugadors.map(x => ({ qui:x.nom, av:x.av, nota:null })) : estat.jugadors.map((n, i) => ({ qui:n, av:estat.avatars[i], nota:null }))).filter(x => !tenen.has(x.qui.toLowerCase())));
    const alt = $('jugadors').clientHeight, files = vw => Math.max(1, Math.floor(alt / (innerWidth * vw)));
    const molts = tots.length > files(.0262), caben = molts ? 2 * files(.0226) : files(.0262), pag = Math.floor(Date.now() / 8000) % Math.max(1, Math.ceil(tots.length / caben));
    $('jugadors').className = molts ? 'molts' : '';
    $('jugadors').replaceChildren(...tots.slice(pag * caben, (pag + 1) * caben).map(x =>
      el('li', {}, el('span', { textContent:x.av + ' ' + x.qui }), el('b', { textContent:x.nota === null ? '–' : nota(x.nota) }))));
  }
  async function seguent() {
    if (ocupat) return;
    ocupat = true; torn++; clearInterval(rellotge);
    try { rep(await api('seguent', { de: estat && estat.ara ? estat.ara.qid : '' })); }
    catch (e) { avis(e.message); rellotge = setTimeout(() => { if (fase === 'nota') seguent(); }, 3000); }
    finally { ocupat = false; }
  }
  function rep(e) {
    estat = e; pintaQr(e.codi);
    pintaRonda(fase === 'canta' && e.ara && e.ara.tall ? ($('ronda').querySelector('b') || {}).textContent : '');
    const caben = e.joc ? 2 : 3;
    $('cuaTv').replaceChildren(...(e.cua.length ? [el('li', { className:'cap', textContent:'Després' })] : []), ...e.cua.slice(0, caben).map(x => el('li', {}, el('b', { textContent:x.av + ' ' + x.qui }), el('span', { textContent:x.titol }))),
      ...(e.cua.length > caben ? [el('li', { textContent:'i ' + (e.cua.length - caben) + ' més' })] : []));
    pintaJug();
    if (fase === 'parat') return;
    if (e.joc) return repJoc(e);
    if (e.ara) { if (e.ara.qid !== qid) reprenOIntro(e.ara); return; }
    if (qid || fase !== 'espera') { clearInterval(rellotge); para(); }
    fase = 'espera'; qid = '';
    if (e.classificacio.length) cartellClas('Demana una altra cançó des del mòbil');
    else cartell('', 'Qui comença?', 'Escaneja el QR i demana la primera cançó');
  }
  const volta = async () => {
    if (!ocupat) {
      try {
        const t = torn, e = await api('estat');
        if (!ocupat && t === torn) { // descarta respostes antigues
          rep(e); if (fase === 'espera' && !e.joc && e.cua.length) await seguent(); }
      } catch (er) { avis(er.message); }
    }
    setTimeout(volta, 2000);
  };

  $('bComenca').disabled = true;
  window.onYouTubeIframeAPIReady = () => {
    yt = new YT.Player('yt', { width:'100%', height:'100%', playerVars:{ autoplay:0, rel:0, playsinline:1, origin:location.origin },
      events:{
        onReady: () => { $('bComenca').disabled = false; },
        onStateChange: ev => { sona = ev.data === 1; if (ev.data === 0) acaba(); if (ev.data === 1) $('bPausa').textContent = 'Pausa'; if (ev.data === 2) $('bPausa').textContent = 'Continua'; },
        onError: () => altreVideo(true)
      } });
  };
  document.head.append(el('script', { src:'https://www.youtube.com/iframe_api', onerror:() => avis('No s\'ha pogut carregar YouTube.') }));

  $('bComenca').onclick = () => { $('bComenca').remove(); fase = 'espera'; if (estat) rep(estat); };
  $('bSalta').onclick = () => { if (estat && estat.ara && fase !== 'parat') seguent(); };
  $('bPausa').onclick = () => { if (fase === 'canta') yt.getPlayerState() === 2 ? yt.playVideo() : yt.pauseVideo(); };
  $('bAltre').onclick = () => altreVideo(false);
  $('bPle').onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen().catch(() => avis('Prem F11 per a la pantalla completa.'));
  $('bSurt').onclick = () => {
    if (fase !== 'parat' && !confirm('Vols sortir a la pàgina d\'inici?\n\nLa partida queda desada: hi podràs tornar amb els mateixos jugadors, cua i notes.')) return;
    location.href = location.pathname;
  };
  if (navigator.wakeLock) { const w = () => navigator.wakeLock.request('screen').catch(() => {}); w(); document.addEventListener('visibilitychange', () => { if (!document.hidden) w(); }); }
  volta();
}
</script>
</body>
</html>
