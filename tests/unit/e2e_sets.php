<?php
// The case sets of tests/e2e.php, built from the environment definitions without running Lando.

require_once LENV_ROOT . '/tests/e2e/runner.php';

function pairs_of(array $case): array
{
    $keys  = array_keys($case);
    $pairs = [];
    foreach ($keys as $i => $a) {
        foreach (array_slice($keys, $i + 1) as $b) {
            $pairs[] = "{$a}={$case[$a]}|{$b}={$case[$b]}";
        }
    }

    return $pairs;
}

foreach (environment_names() as $type) {
    test("e2e sets: every {$type} case of the all set passes the environment rules and skips the exclusions", function () use ($type) {
        $env  = load_environment($type);
        $spec = e2e_spec($type);

        foreach (e2e_all_combinations($type) as $case) {
            assert_true(environment_values_valid($env, $case), 'invalid case: ' . case_label($case));
            foreach ($spec['exclude'] ?? [] as $key => $values) {
                assert_true(!in_array($case[$key] ?? null, $values, true), 'excluded value in ' . case_label($case));
            }
            foreach ($spec['fixed'] ?? [] as $key) {
                assert_true(!array_key_exists($key, $case), "fixed question {$key} is multiplied");
            }
        }
    });

    test("e2e sets: the {$type} pairs set covers every pair the all set contains", function () use ($type) {
        $all   = e2e_all_combinations($type);
        $pairs = e2e_pairwise($all);

        $needed = array_unique(array_merge(...array_map('pairs_of', $all)));
        $have   = array_unique(array_merge(...array_map('pairs_of', $pairs)));
        assert_same([], array_values(array_diff($needed, $have)));
        assert_true(count($pairs) <= count($all), 'pairs should not be bigger than all');
    });

    test("e2e sets: every {$type} smoke case is a valid combination", function () use ($type) {
        $all = array_map('case_label', e2e_all_combinations($type));
        foreach (e2e_spec($type)['smoke'] as $case) {
            assert_true(in_array(case_label($case), $all, true), 'smoke case not in all: ' . case_label($case));
        }
    });
}

test('e2e sets: WordPress has 144 combinations (5 PHP x 4 databases x 3 tools x 3 webservers, minus FrankenPHP below PHP 8.2)', function () {
    assert_same(144, count(e2e_all_combinations('wordpress')));
});

test('e2e sets: the cleanup removes the Lando certificates of its own project, and nothing else', function () {
    $home = scratch_dir();
    mkdir($home . '/.lando/certs', 0755, true);
    foreach (['appserver.lenve2e99.crt', 'mail.lenve2e99.key', 'appserver.lenve2e9.crt', 'appserver.give.crt', 'LandoCA.crt'] as $file) {
        touch($home . '/.lando/certs/' . $file);
    }

    $realHome = getenv('HOME');
    putenv('HOME=' . $home);
    try {
        $ctx = new E2eContext(scratch_dir(), ['type' => 'wordpress'], [], 99, scratch_dir());
        e2e_cleanup_leftovers($ctx);
    } finally {
        putenv('HOME=' . $realHome);
    }

    $left = array_values(array_diff(scandir($home . '/.lando/certs'), ['.', '..']));
    sort($left);
    assert_same(['LandoCA.crt', 'appserver.give.crt', 'appserver.lenve2e9.crt'], $left);
});
