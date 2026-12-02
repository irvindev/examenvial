<?php
// Progreso del alumno: intentos, evolución, dominio por tema, probabilidad de aprobar y recomendaciones.
declare(strict_types=1);

const APRUEBA_PROPORCION = 35 / 40;
const MIN_RESPUESTAS_ESTIMAR = 20; // por debajo de esto la probabilidad es poco fiable
const PESO_PREVIO = 3;             // cuántas "respuestas imaginarias" aporta el promedio general a cada tema

/** Última respuesta del usuario a cada pregunta: [pregunta_id => 1|0]. Refleja lo que sabe hoy. */
function ultimas_respuestas(int $uid): array
{
    $st = db()->prepare('SELECT r.pregunta_id, r.correcta FROM respuestas r
                           JOIN (SELECT pregunta_id, MAX(id) AS mid FROM respuestas WHERE usuario_id = ? GROUP BY pregunta_id) x ON x.mid = r.id');
    $st->execute([$uid]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[(int) $r['pregunta_id']] = (int) $r['correcta'];
    return $out;
}

function ids_categoria(array $c): array
{
    return array_values(array_unique(array_merge(...$c['partes'])));
}

/** ln Γ(x) (aproximación de Lanczos), para la beta-binomial. */
function ln_gamma(float $x): float
{
    static $g = [676.5203681218851, -1259.1392167224028, 771.32342877765313, -176.61502916214059,
                 12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7];
    if ($x < 0.5) return log(M_PI / sin(M_PI * $x)) - ln_gamma(1 - $x);
    $x -= 1;
    $a = 0.99999999999980993;
    $t = $x + 7.5;
    foreach ($g as $i => $c) $a += $c / ($x + $i + 1);
    return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($a);
}

/** P(X >= kmin) con X ~ BetaBinomial(n, a, b). */
function cola_beta_binomial(int $n, int $kmin, float $a, float $b): float
{
    $lnB = fn(float $x, float $y) => ln_gamma($x) + ln_gamma($y) - ln_gamma($x + $y);
    $base = $lnB($a, $b);
    $s = 0.0;
    for ($k = $kmin; $k <= $n; $k++) {
        $lnC = ln_gamma($n + 1) - ln_gamma($k + 1) - ln_gamma($n - $k + 1);
        $s += exp($lnC + $lnB($k + $a, $n - $k + $b) - $base);
    }
    return max(0.0, min(1.0, $s));
}

/** Dominio por tema y probabilidad de aprobar el examen oficial de una categoría. */
function estimar_categoria(array $c, array $ultimas, float $promedio): array
{
    $P = balotario()['preguntas'];
    $pool = ids_categoria($c);
    $temas = [];
    foreach ($pool as $id) {
        $t = $P[$id]['t'];
        $temas[$t] ??= ['tema' => $t, 'preguntas' => 0, 'respondidas' => 0, 'aciertos' => 0, 'falladas' => 0];
        $temas[$t]['preguntas']++;
        if (isset($ultimas[$id])) {
            $temas[$t]['respondidas']++;
            $ultimas[$id] ? $temas[$t]['aciertos']++ : $temas[$t]['falladas']++;
        }
    }
    $N = count($pool);
    $respondidas = 0;
    $p = 0.0;
    foreach ($temas as &$t) {
        // dominio suavizado: con pocas respuestas se acerca al promedio general del alumno
        $t['dominio'] = ($t['aciertos'] + PESO_PREVIO * $promedio) / ($t['respondidas'] + PESO_PREVIO);
        $t['acierto'] = $t['respondidas'] ? $t['aciertos'] / $t['respondidas'] : null;
        $t['peso'] = $t['preguntas'] / $N;
        $p += $t['peso'] * $t['dominio'];
        $respondidas += $t['respondidas'];
    }
    unset($t);

    $n = array_sum($c['elegir']);
    $min = (int) ceil($n * APRUEBA_PROPORCION);
    // incertidumbre: cuantas más preguntas distintas respondió, más concentrada la estimación
    $k = min($respondidas, 200) + 2;
    $prob = cola_beta_binomial($n, $min, max(0.01, $p * $k), max(0.01, (1 - $p) * $k));

    usort($temas, fn($x, $y) => $x['dominio'] <=> $y['dominio']);
    return [
        'cat' => $c['id'], 'n_examen' => $n, 'minimo' => $min,
        'preguntas' => $N, 'respondidas' => $respondidas,
        'cobertura' => $N ? $respondidas / $N : 0,
        'acierto_esperado' => $p, 'nota_esperada' => round($p * $n, 1),
        'probabilidad' => $prob, 'suficiente' => $respondidas >= MIN_RESPUESTAS_ESTIMAR,
        'falladas' => array_sum(array_column($temas, 'falladas')),
        'temas' => $temas,
    ];
}

function recomendaciones(array $est): array
{
    $out = [];
    foreach ($est['temas'] as $t) {
        if (count($out) >= 3) break;
        if ($t['respondidas'] === 0) {
            $out[] = $t + ['motivo' => "Aún no practicas este tema ({$t['preguntas']} preguntas en tu balotario)."];
        } elseif ($t['dominio'] < APRUEBA_PROPORCION) {
            $pct = (int) round(($t['acierto'] ?? 0) * 100);
            $out[] = $t + ['motivo' => "Aciertas el $pct % (" . $t['aciertos'] . ' de ' . $t['respondidas'] . ')'
                . ($t['falladas'] ? " y tienes {$t['falladas']} pregunta" . ($t['falladas'] > 1 ? 's' : '') . ' por corregir.' : '.')];
        }
    }
    return $out;
}

function progreso_usuario(array $u, string $catPedida = ''): array
{
    $uid = (int) $u['id'];
    $st = db()->prepare('SELECT categoria, modo, opcion, preguntas, correctas, respondidas, creado_en, terminado_en
                           FROM practicas WHERE usuario_id = ? ORDER BY id');
    $st->execute([$uid]);
    $practicas = $st->fetchAll();

    $terminadas = array_values(array_filter($practicas, fn($p) => $p['terminado_en'] !== null));
    $simulacros = array_values(array_filter($terminadas, fn($p) => $p['modo'] === 'examen'));
    $aprobados  = array_filter($simulacros, fn($p) => (int) $p['correctas'] >= (int) ceil($p['preguntas'] * APRUEBA_PROPORCION));

    $ultimas = ultimas_respuestas($uid);
    $promedio = $ultimas ? array_sum($ultimas) / count($ultimas) : 0.6;

    // categoría: la pedida, o la que más practica, o A-I
    $usadas = array_count_values(array_column($practicas, 'categoria'));
    arsort($usadas);
    $catId = categoria($catPedida) ? $catPedida : (array_key_first($usadas) ?? 'A-I');
    $est = estimar_categoria(categoria($catId) ?? balotario()['categorias'][0], $ultimas, $promedio);

    // la evolución usa solo simulacros de la categoría elegida (mismo formato que el examen); las prácticas y repasos alimentan el dominio por tema
    $serie = [];
    foreach (array_slice(array_values(array_filter($simulacros, fn($p) => $p['categoria'] === $catId)), -30) as $p) {
        $total = (int) $p['preguntas'];
        if ($total === 0) continue;
        $serie[] = [
            'fecha' => date('d/m', strtotime($p['terminado_en'])), 'fecha_larga' => date('d/m/Y H:i', strtotime($p['terminado_en'])),
            'cat' => $p['categoria'], 'modo' => $p['modo'], 'correctas' => (int) $p['correctas'], 'total' => $total,
            'pct' => round((int) $p['correctas'] / $total * 100, 1),
        ];
    }


    $ultimos5 = array_slice(array_column($serie, 'pct'), -5);
    return [
        'acceso' => [
            'admin' => $u['rol'] === 'admin', 'total' => tiene_acceso_total($u), 'vencido' => acceso_vencido($u),
            'hasta' => fecha_larga($u['acceso_hasta']), 'dias' => dias_restantes($u['acceso_hasta']),
            'gratis' => tiene_acceso_total($u) ? null : usos_gratis_restantes($u),
        ],
        'intentos' => [
            'iniciados' => count($practicas), 'terminados' => count($terminadas),
            'simulacros' => count($simulacros), 'aprobados' => count($aprobados),
            'preguntas_respondidas' => count($ultimas),
            'promedio_ultimos' => $ultimos5 ? round(array_sum($ultimos5) / count($ultimos5), 1) : null,
            'mejor' => $serie ? max(array_column($serie, 'pct')) : null,
        ],
        'serie' => $serie,
        'categorias_usadas' => array_keys($usadas),
        'estimacion' => $est,
        'recomendaciones' => recomendaciones($est),
    ];
}
