<?php
/* Partida de 5 rondes: normes, cançons proposades i reptes. El carrega index.php. */
declare(strict_types=1);

const RONDES = [
    1 => ['nom' => 'Escalfament', 'text' => 'Cadascú canta la cançó que ha triat. Dos minuts per cançó, a totes les rondes.'],
    2 => ['nom' => 'La tria el rival', 'text' => 'Surten 3 èxits i els rivals voten quin et toca.'],
    3 => ['nom' => 'Duets a sorteig', 'text' => 'L\'app fa els grups i cada grup tria la seva cançó. Tots s\'emporten la mateixa nota.'],
    4 => ['nom' => 'Repte secret', 'text' => 'Canta la teva cançó fent el que digui la pantalla. A mitja cançó, el repte canvia! Només compta el vot del públic.'],
    5 => ['nom' => 'Gran final', 'text' => 'Cançó lliure i punts dobles. Comença qui va últim.'],
];
const RANURES = [1, 4, 5];             // rondes on cadascú tria la seva cançó
const TALL = [1 => 120, 2 => 120, 3 => 120, 4 => 120, 5 => 120]; // segons

const EXITS_ES = ['Mecano – Hijo de la Luna', 'Mecano – Me cuesta tanto olvidarte', 'Alaska y Dinarama – A quién le importa',
    'Nino Bravo – Libre', 'Nino Bravo – Un beso y una flor', 'Raphael – Mi gran noche', 'Rocío Jurado – Como una ola',
    'Camilo Sesto – Vivir así es morir de amor', 'Jeanette – Soy rebelde', 'Luis Miguel – La incondicional',
    'Juanes – La camisa negra', 'Chenoa – Cuando tú vas', 'David Bisbal – Ave María', 'La Oreja de Van Gogh – Rosas',
    'Amaral – Sin ti no soy nada', 'El Canto del Loco – Zapatillas', 'Hombres G – Devuélveme a mi chica', 'Duncan Dhu – Cien gaviotas',
    'Seguridad Social – Chiquilla', 'Ricky Martin – La copa de la vida', 'Enrique Iglesias – Bailando', 'Marc Anthony – Vivir mi vida',
    'Paulina Rubio – Ni una sola palabra', 'Las Ketchup – Aserejé', 'Fórmula V – Eva María', 'Georgie Dann – La barbacoa',
    'Julio Iglesias – Soy un truhán, soy un señor', 'Joaquín Sabina – 19 días y 500 noches', 'Alejandro Sanz – Corazón partío',
    'Laura Pausini – La soledad', 'Eros Ramazzotti – La cosa más bella', 'Raffaella Carrà – Hay que venir al sur', 'Shakira – Antología',
    'Estopa – Como Camarón'];
const EXITS_EN = ['ABBA – Dancing Queen', 'ABBA – Mamma Mia', 'Queen – I Want to Break Free', 'Queen – Don\'t Stop Me Now',
    'Gloria Gaynor – I Will Survive', 'Village People – Y.M.C.A.', 'Whitney Houston – I Wanna Dance with Somebody', 'Madonna – La Isla Bonita',
    'Cyndi Lauper – Girls Just Want to Have Fun', 'Michael Jackson – Billie Jean', 'Bon Jovi – Livin\' on a Prayer',
    'Journey – Don\'t Stop Believin\'', 'Toto – Africa', 'a-ha – Take On Me', 'Rick Astley – Never Gonna Give You Up',
    'Wham! – Wake Me Up Before You Go-Go', 'Bonnie Tyler – Total Eclipse of the Heart', 'Spice Girls – Wannabe',
    'Backstreet Boys – I Want It That Way', 'Britney Spears – Baby One More Time', 'Céline Dion – My Heart Will Go On',
    'Elvis Presley – Can\'t Help Falling in Love', 'The Beatles – Hey Jude', 'The Beatles – Let It Be', 'The Police – Every Breath You Take',
    'Robbie Williams – Angels', 'Oasis – Wonderwall', 'Cher – Believe', 'Tina Turner – The Best', 'Survivor – Eye of the Tiger',
    'Neil Diamond – Sweet Caroline', 'Adele – Someone Like You', 'Lady Gaga – Bad Romance'];
const DUETS = ['Pimpinela – Olvídame y pega la vuelta', 'Grease – You\'re the One That I Want', 'Grease – Summer Nights',
    'Dirty Dancing – The Time of My Life', 'Elton John y Kiki Dee – Don\'t Go Breaking My Heart', 'Sonny & Cher – I Got You Babe',
    'Lady Gaga y Bradley Cooper – Shallow', 'Shakira y Alejandro Sanz – La tortura', 'Amaia y Alfred – Tu canción',
    'Andy y Lucas – Son de amores', 'Baccara – Yes Sir, I Can Boogie', 'Azúcar Moreno – Devórame otra vez',
    'Queen y David Bowie – Under Pressure', 'Carlos Vives y Shakira – La bicicleta', 'Luis Fonsi – Despacito',
    'Marvin Gaye y Tammi Terrell – Ain\'t No Mountain High Enough', 'Los del Río – Macarena', 'Joe Cocker y Jennifer Warnes – Up Where We Belong',
    'Dúo Dinámico – Resistiré', 'Ella Baila Sola – Lo echamos a suertes', 'Miguel Bosé y Paulina Rubio – Nena',
    'Aladdin – Un mundo ideal'];

const REPTES = ['💃 Balla Bollywood mentre cantes', '🤖 Canta com un robot que es queda sense bateria', '🎭 Canta com una diva de l\'òpera',
    '🐔 Mou-te com una gallina i cacareja al final de cada frase', '👶 Canta amb veu de nadó', '😭 Canta plorant com si t\'haguessin deixat',
    '🧟 Canta i camina com un zombi', '🕺 Fes de John Travolta: el dit amunt i avall sense parar', '🥶 Canta tremolant de fred',
    '🤠 Canta com un vaquer dalt del cavall', '🧛 Canta com el comte Dràcula seduint el públic', '🐌 Balla a càmera lenta tota l\'estona',
    '💪 Fes esquats al ritme de la cançó', '🌹 Canta agenollat i declara\'t a algú del públic', '📺 Canta com si presentessis el telenotícies',
    '🎸 Fes un solo de guitarra invisible cada vegada que puguis', '🦩 Canta aguantant-te amb una sola cama', '😐 Canta sense somriure. El públic pot fer ganyotes',
    '🩰 Balla ballet clàssic', '🐒 Fes el mico: grata\'t i salta', '👵 Canta com la iaia quan busca les ulleres', '🥊 Canta mentre boxes amb un rival invisible',
    '🏋️ Fes veure que aixeques peses a cada tornada', '🧘 Canta fent postures de ioga', '💂 Canta tibat com un guàrdia reial', '🤫 Canta xiuxiuejant com si fos un secret',
    '🐟 Canta com si estiguessis sota l\'aigua', '👑 Saluda com la reina d\'Anglaterra a cada frase', '🍝 Fes cara de menjar espaguetis entre frase i frase',
    '🏄 Canta fent surf dalt d\'una onada gegant', '🎤 Fes cantar el públic: passa el micro a algú diferent a cada tornada', '💅 Desfila com una supermodel',
    '🕵️ Canta amagant-te com un espia', '🧜 Assegut a terra, canta com una sirena', '🤧 Canta com si estiguessis molt refredat', '🦖 Mou-te com un tiranosaure amb els braços curts',
    '🥁 Canta picant el ritme amb tot el cos', '💃 Balla flamenc amb molta passió', '🚁 Canta com si parlessis des d\'un helicòpter', '🧙 Llança encanteris al públic mentre cantes'];

function en_joc(array $d): bool { return !empty($d['joc']); }

/** Claus dels jugadors: tots mentre s'espera, i els que van començar un cop engegada la partida. */
function claus(array $d): array {
    return $d['joc']['fase'] === 'sala' ? array_keys($d['jugadors'] ?? []) : $d['joc']['jug'];
}
function noms_de(array $d, array $ks): string {
    $n = array_map(fn($k) => $d['jugadors'][$k] ?? '?', $ks);
    $ultim = array_pop($n);
    return $n ? implode(', ', $n) . ' i ' . $ultim : (string)$ultim;
}
function avatars_de(array $d, array $ks): string {
    return implode('', array_map(fn($k) => $d['avatars'][$k] ?? '🎤', $ks));
}
function falten_canco(array $d, int $r): array {
    return in_array($r, RANURES, true) ? array_values(array_filter(claus($d), fn($k) => !isset($d['joc']['cancons'][$k][$r]))) : [];
}
function multiplica(array $d, string $k, int $r): int {
    return ($r === 5 ? 2 : 1) * (($d['joc']['comodi'][$k] ?? 0) === $r ? 2 : 1);
}
/** clau => [punts, actuacions]. La cançó actual compta quan la tele n'ha ensenyat la nota. */
function punts(array $d): array {
    $p = array_fill_keys(claus($d), [0.0, 0]);
    $fetes = $d['fetes'];
    if (!empty($d['ara']['rev'])) $fetes[] = $d['ara'] + ['nota' => nota_final($d['ara'])];
    foreach ($fetes as $x) {
        if ($x['nota'] === null) continue;
        foreach ($x['jug'] as $k) {
            if (!isset($p[$k])) continue;
            $p[$k][0] += $x['nota'] * multiplica($d, $k, $x['ronda']);
            $p[$k][1]++;
        }
    }
    return $p;
}
function classificacio_joc(array $d): array {
    $r = [];
    foreach (punts($d) as $k => [$t, $n]) if ($n) $r[] = ['qui' => $d['jugadors'][$k] ?? '?', 'av' => avatars_de($d, [$k]), 'nota' => round($t, 1), 'n' => $n];
    usort($r, fn($a, $b) => $b['nota'] <=> $a['nota']);
    return $r;
}

/** Tres cançons que encara no han sortit; a la ronda 2, sempre amb castellà i anglès. */
function proposa(array &$d, int $ronda): array {
    $queden = function (array $llista) use (&$d) {
        $l = array_values(array_diff($llista, $d['joc']['usades'])) ?: $llista;
        shuffle($l);
        return $l;
    };
    if ($ronda === 3) $o = array_slice($queden(DUETS), 0, 3);
    else {
        $es = $queden(EXITS_ES); $en = $queden(EXITS_EN);
        $o = [$es[0], $en[0], random_int(0, 1) ? $es[1] : $en[1]];
        shuffle($o);
    }
    $d['joc']['usades'] = array_merge($d['joc']['usades'], $o);
    return $o;
}
/** Qui decideix la cançó: els rivals a la ronda 2; si no, els mateixos que canten. */
function electors(array $d, array $a): array {
    return $a['ronda'] === 2 ? array_values(array_diff($d['joc']['jug'], $a['jug'])) : $a['jug'];
}

function munta_ronda(array &$d, int $r): void {
    $j = &$d['joc'];
    if ($r === 1) {
        $j['jug'] = array_keys($d['jugadors']);
        shuffle($j['jug']);
    }
    $grups = array_map(fn($k) => [$k], $j['jug']);
    if ($r === 3) {
        $m = $j['jug'];
        shuffle($m);
        $grups = array_chunk($m, 2);
        if (count($grups) > 1 && count(end($grups)) === 1) { $sol = array_pop($grups); $grups[count($grups) - 1][] = $sol[0]; }
    }
    if ($r === 5) {
        $p = punts($d);
        usort($grups, fn($a, $b) => $p[$a[0]][0] <=> $p[$b[0]][0]);
    }
    $j['ronda'] = $r;
    $j['fase'] = 'canta';
    $reptes = REPTES;
    shuffle($reptes);
    $d['cua'] = [];
    foreach ($grups as $g) {
        $c = in_array($r, RANURES, true) ? $j['cancons'][$g[0]][$r] ?? null : null;
        $x = ['qid' => bin2hex(random_bytes(5)), 'id' => $c['id'] ?? '', 'titol' => $c['titol'] ?? '', 'qui' => '',
              'mobil' => substr($g[0], 1), 'jug' => $g, 'ronda' => $r];
        if (!$c) $x += ['opcions' => proposa($d, $r), 'tria' => []];
        if ($r === 4) $x['reptes'] = array_splice($reptes, 0, 2);
        $d['cua'][] = $x;
    }
    $d['ara'] = array_shift($d['cua']) + ['vots' => []];
}

/** Passa l'actuació actual a la llista de fetes, amb la nota. */
function desa_actuacio(array &$d): void {
    $f = $d['ara'] + ['afi' => null];
    $d['fetes'][] = ['jug' => $f['jug'], 'ronda' => $f['ronda'], 'nota' => nota_final($f), 'public' => mitjana($f['vots']),
        'afi' => $f['ronda'] === 4 ? null : $f['afi']]; // fent el pallasso no es mesura l'afinació
}

/** Ronda on s'aplicaria el comodí si es fes servir ara mateix; 0 si no es pot. */
function ronda_comodi(array $d, string $k): int {
    $j = $d['joc'];
    if (isset($j['comodi'][$k]) || !in_array($k, claus($d), true)) return 0;
    if ($j['fase'] === 'canta') {
        $torns = $d['cua'];
        if ($d['ara'] && empty($d['ara']['ini'])) $torns[] = $d['ara'];
        $em_toca = array_filter($torns, fn($x) => in_array($k, $x['jug'], true));
        return $em_toca && $j['ronda'] <= 4 ? $j['ronda'] : 0;
    }
    return $j['fase'] !== 'final' && $j['ronda'] < 4 ? $j['ronda'] + 1 : 0;
}

function premis(array $d): array {
    $mit = function (string $camp) use ($d) {
        $v = [];
        foreach ($d['fetes'] as $x) if (isset($x[$camp])) foreach ($x['jug'] as $k) $v[$k][] = $x[$camp];
        $v = array_map(fn($l) => array_sum($l) / count($l), $v);
        arsort($v);
        return $v;
    };
    $r = [];
    $posa = function ($icona, $nom, $k, $text) use (&$r, $d) { $r[] = ['icona' => $icona, 'nom' => $nom, 'qui' => avatars_de($d, [$k]) . ' ' . ($d['jugadors'][$k] ?? '?'), 'text' => $text]; };
    $n = fn($x) => number_format($x, 1, ',', '');
    if ($v = $mit('public')) $posa('❤️', 'Favorit del públic', array_key_first($v), 'Mitjana de vots: ' . $n(reset($v)));
    $a = $mit('afi');
    if ($a) $posa('🎯', 'Millor afinació', array_key_first($a), round(reset($a) * 100) . '% d\'afinació');
    $millor = null;
    foreach ($d['fetes'] as $x) if ($x['nota'] !== null && ($millor === null || $x['nota'] > $millor['nota'])) $millor = $x;
    if ($millor) $r[] = ['icona' => '🌟', 'nom' => 'Actuació de la nit', 'qui' => avatars_de($d, $millor['jug']) . ' ' . noms_de($d, $millor['jug']), 'text' => $n($millor['nota']) . ' a «' . RONDES[$millor['ronda']]['nom'] . '»'];
    $g = count($a) > 1 ? $a : $v;
    if (count($g) > 1) $posa('🐔', 'Gallina d\'or', array_key_last($g), 'Per cantar amb el cor i no amb l\'oïda');
    return $r;
}

function estat_joc(array $d, string $mobil): array {
    $j = $d['joc'];
    $jo = 'm' . $mobil;
    $jug = claus($d);
    $seg = $j['fase'] === 'canta' || $j['fase'] === 'final' ? 0 : $j['ronda'] + 1;
    $soc = in_array($jo, $jug, true);
    $obertes = $soc && $j['fase'] !== 'final' ? array_values(array_filter(RANURES, fn($r) => $r > $j['ronda'])) : [];
    $cap = fn($r) => $r ? ['n' => $r] + RONDES[$r] : null;
    return ['fase' => $j['fase'], 'ronda' => $cap($j['ronda']), 'seguent' => $cap($seg), 'jugo' => $soc,
        'jugadors' => array_map(fn($k) => ['nom' => $d['jugadors'][$k] ?? '?', 'av' => avatars_de($d, [$k]), 'llest' => isset($j['cancons'][$k][1])], $jug),
        'falten' => $seg ? array_map(fn($k) => $d['jugadors'][$k] ?? '?', falten_canco($d, $seg)) : [],
        'obertes' => array_map(fn($r) => ['r' => $r, 'nom' => RONDES[$r]['nom'], 'titol' => $j['cancons'][$jo][$r]['titol'] ?? ''], $obertes),
        'comodi' => $j['comodi'][$jo] ?? 0, 'potComodi' => $mobil !== '' ? ronda_comodi($d, $jo) : 0,
        'premis' => $j['fase'] === 'final' ? premis($d) : []];
}
/** Dades de l'actuació actual que només existeixen a la partida. */
function estat_ara(array $d, string $mobil): array {
    $a = $d['ara'];
    $el = electors($d, $a);
    $comodi = array_values(array_filter($a['jug'], fn($k) => ($d['joc']['comodi'][$k] ?? 0) === $a['ronda']));
    $r = ['ronda' => $a['ronda'], 'tall' => TALL[$a['ronda']] ?? 0, 'reptes' => $a['reptes'] ?? [],
          'comodi' => $comodi ? noms_de($d, $comodi) : '', 'falla' => !empty($a['falla'])];
    if ($a['id'] === '') {
        $vots = array_count_values($a['tria']);
        $r += ['opcions' => array_map(fn($t, $i) => ['t' => $t, 'n' => $vots[$i] ?? 0], $a['opcions'], array_keys($a['opcions'])),
               'potTriar' => in_array('m' . $mobil, $el, true), 'meva_tria' => $a['tria']['m' . $mobil] ?? -1,
               'faltenTria' => array_values(array_map(fn($k) => $d['jugadors'][$k] ?? '?', array_filter($el, fn($k) => !isset($a['tria'][$k]))))];
    }
    return $r;
}

/** Accions de la partida. Retorna null si l'acció no és d'aquí. */
function api_joc(string $accio, array $p, array $d, string $mobil, bool $amf): ?array {
    $jo = 'm' . $mobil;
    $qid = (string)($p['qid'] ?? '');
    $canco = function () use ($p) {
        $c = ['id' => (string)($p['id'] ?? ''), 'titol' => retalla((string)($p['titol'] ?? ''), 150)];
        if (!preg_match('/^[\w-]{11}$/', $c['id']) || $c['titol'] === '') throw new Avis('Falta la cançó.');
        return $c;
    };
    switch ($accio) {
        case 'demana': throw new Avis('Ara esteu jugant una partida. Tria la cançó de la teva ronda.');

        case 'tria_canco':
            $c = $canco();
            $r = (int)($p['r'] ?? 0);
            return dades(function (&$d) use ($c, $r, $jo, $mobil) {
                if (!in_array($jo, claus($d), true)) throw new Avis('La partida ja ha començat. Pots votar com a públic.');
                if (!in_array($r, RANURES, true) || $r <= $d['joc']['ronda']) throw new Avis('Aquesta ronda ja ha començat.');
                $d['joc']['cancons'][$jo][$r] = $c;
                return estat($d, $mobil);
            });

        case 'canco_ara': // rescat: el cercador ha fallat i la posa qui canta
            $c = $canco();
            return dades(function (&$d) use ($c, $qid, $jo, $mobil) {
                if ($d['ara'] && $d['ara']['qid'] === $qid && !empty($d['ara']['falla']) && in_array($jo, $d['ara']['jug'], true)) {
                    $d['ara']['id'] = $c['id']; $d['ara']['titol'] = $c['titol']; $d['ara']['falla'] = false;
                }
                return estat($d, $mobil);
            });

        case 'opcio':
            return dades(function (&$d) use ($p, $qid, $jo, $mobil) {
                $o = (int)($p['o'] ?? -1);
                if ($d['ara'] && $d['ara']['qid'] === $qid && $d['ara']['id'] === '' && isset($d['ara']['opcions'][$o]) && in_array($jo, electors($d, $d['ara']), true)) $d['ara']['tria'][$jo] = $o;
                return estat($d, $mobil);
            });

        case 'comodi':
            return dades(function (&$d) use ($jo, $mobil) {
                $r = ronda_comodi($d, $jo);
                if (!$r) throw new Avis('Ara no pots fer servir el comodí.');
                $d['joc']['comodi'][$jo] = $r;
                return estat($d, $mobil);
            });
    }
    if (!$amf) return null;
    switch ($accio) {
        case 'ronda':
            return dades(function (&$d) use ($p, $mobil) {
                $r = (int)($p['n'] ?? 0);
                $j = $d['joc'];
                if (!in_array($j['fase'], ['sala', 'resum'], true) || $r !== $j['ronda'] + 1 || $r > 5) return estat($d, $mobil);
                if ($r === 1) {
                    if (count($d['jugadors']) < 2) throw new Avis('Calen almenys 2 jugadors.');
                    if (falten_canco($d, 1)) throw new Avis('Encara hi ha jugadors que no han triat cançó.');
                }
                munta_ronda($d, $r);
                return estat($d, $mobil);
            });

        case 'saltaronda': // a mitja ronda o abans de començar-la
            return dades(function (&$d) use ($p, $mobil) {
                $n = (int)($p['n'] ?? 0);
                $j = &$d['joc'];
                if (!($j['fase'] === 'canta' && $j['ronda'] === $n) && !($j['fase'] === 'resum' && $j['ronda'] + 1 === $n)) return estat($d, $mobil);
                if (!empty($d['ara']['rev'])) desa_actuacio($d); // la nota ja s'havia ensenyat
                $d['ara'] = null;
                $d['cua'] = [];
                $j['ronda'] = $n;
                $j['fase'] = $n === 5 ? 'final' : 'resum';
                $han = [];
                foreach ($d['fetes'] as $x) if ($x['ronda'] === $n) $han = array_merge($han, $x['jug']);
                foreach ($j['comodi'] as $k => $r) if ($r === $n && !in_array($k, $han, true)) unset($j['comodi'][$k]); // no l'ha pogut fer servir
                unset($j);
                return estat($d, $mobil);
            });

        case 'enrere': // desfà l'última ronda jugada per poder-la repetir
            return dades(function (&$d) use ($p, $mobil) {
                $r = $d['joc']['ronda'];
                if ($d['joc']['fase'] !== 'resum' || $r < 1 || $r !== (int)($p['n'] ?? 0)) return estat($d, $mobil);
                $d['fetes'] = array_values(array_filter($d['fetes'], fn($x) => $x['ronda'] !== $r));
                $d['joc']['comodi'] = array_filter($d['joc']['comodi'], fn($x) => $x < $r);
                $d['joc']['ronda'] = $r - 1;
                if ($r === 1) $d['joc']['fase'] = 'sala';
                return estat($d, $mobil);
            });

        case 'expulsa':
            return dades(function (&$d) use ($p, $mobil) {
                if ($d['joc']['fase'] === 'sala') {
                    foreach ($d['jugadors'] as $k => $n) if ($n === ($p['nom'] ?? '')) unset($d['jugadors'][$k], $d['avatars'][$k], $d['joc']['cancons'][$k], $d['joc']['comodi'][$k]);
                }
                return estat($d, $mobil);
            });

        case 'tanca_tria':
            $t = dades(function (&$d) use ($qid) {
                $a = &$d['ara'];
                if (!$a || $a['qid'] !== $qid || $a['id'] !== '' || !empty($a['falla'])) return null;
                $v = array_count_values($a['tria']) ?: array_fill_keys(array_keys($a['opcions']), 0);
                $m = array_keys($v, max($v), true);
                return $a['titol'] = $a['opcions'][$m[array_rand($m)]];
            });
            if ($t !== null) {
                try { $ids = array_column(cerca_yt($d, str_replace(['–', '&'], ' ', $t) . ' karaoke'), 'id'); } catch (Avis $e) { $ids = []; }
                dades(function (&$d) use ($qid, $ids) {
                    if (!$d['ara'] || $d['ara']['qid'] !== $qid) return;
                    $d['ara']['id'] = $ids[0] ?? '';
                    $d['ara']['alt'] = array_slice($ids, 1, 9);
                    $d['ara']['falla'] = !$ids;
                });
            }
            return dades(fn(&$d) => estat($d, $mobil));

        case 'puja': case 'treu': throw new Avis('A la partida, l\'ordre el decideix el sorteig.');
    }
    return null;
}
