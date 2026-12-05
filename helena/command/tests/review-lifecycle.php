<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Command\{CM,CommandStore};
use Synmeron\Helena\Denied;

function reviewRaceWorker(string $recommendation, string $digest, string $decision): void
{
    $db = commandDb();
    $engine = commandEngine(new CommandStore($db));
    $pid = $db->query('SELECT pg_backend_pid()')->fetchColumn();
    fwrite(STDOUT, "$pid\n");
    fflush(STDOUT);
    try {
        $result = cr($engine, actor(110), cq('review recommendation', [
            'mode' => $decision,
            'recommendation' => $recommendation,
            'sha256' => $digest,
        ]), 'review');
        ck($result['decision'] === $decision, 'expected review decision');
        echo "$decision\n";
    } catch (Denied $error) {
        ck($error->reason === 'command_review_conflict', 'expected decision conflict');
        echo "conflict\n";
    }
}

if (($argv[1] ?? null) === 'review-race-worker') {
    reviewRaceWorker($argv[2], $argv[3], $argv[4]);
    exit;
}

$s=commandStore();$e=commandEngine($s);$a=actor(109);$b=actor(110);configPolicy($e,$a,['finance_negative_margin'=>0]);publishFixture($e,$a,financeFixture());$x=captureFixture($e,$a,['finance']);$o=findAlert($e,$a,$x['snapshot'],'finance_negative_margin');$q=cq('alerts',['mode'=>'recommend','ordinal'=>$o,'reviewer'=>$b->id,'sha256'=>$x['sha256']],$x['snapshot']);$r=cr($e,$a,$q,'alerts');$v=['mode'=>'inspect','recommendation'=>$r['recommendation'],'sha256'=>$r['sha256']];$z=cr($e,$b,cq('review recommendation',$v),'review');ck($z['current']&&!isset($z['value']),'redacted independent reviewer');deny(fn()=>$e->respond($a,CM::json(cq('review recommendation',$v))),'command_not_found');$v['mode']='approve';cr($e,$b,cq('review recommendation',$v),'review');$v['mode']='revoke';cr($e,$b,cq('review recommendation',$v),'review');$y=captureFixture($e,$a,['finance']);$r=cr($e,$a,cq('alerts',['mode'=>'recommend','ordinal'=>1,'reviewer'=>$b->id,'sha256'=>$y['sha256']],$y['snapshot']),'alerts');publishFixture($e,$a,financeFixture(1));deny(fn()=>$e->respond($b,CM::json(cq('review recommendation',['mode'=>'approve','recommendation'=>$r['recommendation'],'sha256'=>$r['sha256']]))),'command_stale');echo "Independent review, exact scope, revocation and stale approval suppression: PASS\n";


// Competing decisions have distinct request IDs and separate database sessions.
publishFixture($e, $a, financeFixture(2));
$snapshot = captureFixture($e, $a, ['finance']);
$recommendation = cr($e, $a, cq('alerts', [
    'mode' => 'recommend',
    'ordinal' => 1,
    'reviewer' => $b->id,
    'sha256' => $snapshot['sha256'],
], $snapshot['snapshot']), 'alerts');

$barrier = commandDb();
$workers = [];
$pids = [];
$barrier->beginTransaction();
try {
    // Hold the first application lock until both responders are waiting on it.
    $barrier->query('SELECT pg_advisory_xact_lock(771209)');
    foreach (['approve', 'reject'] as $decision) {
        $worker = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', __FILE__, 'review-race-worker', $recommendation['recommendation'], $recommendation['sha256'], $decision],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
        );
        ck(is_resource($worker), 'start competing reviewer');
        $workers[] = [$worker, $pipes[1]];
    }
    foreach ($workers as [, $output]) {
        stream_set_timeout($output, 2);
        $pid = trim((string) fgets($output));
        ck(ctype_digit($pid), 'review worker database session');
        $pids[] = (int) $pid;
    }
    $waiting = $barrier->prepare("SELECT count(*) FROM pg_locks
        WHERE locktype='advisory' AND classid=0 AND objid=771209
          AND objsubid=1 AND NOT granted AND pid IN (?, ?)");
    $deadline = hrtime(true) + 1_000_000_000;
    do {
        $waiting->execute($pids);
        $bothWaiting = (int) $waiting->fetchColumn() === 2;
        if (!$bothWaiting) {
            usleep(10000);
        }
    } while (!$bothWaiting && hrtime(true) < $deadline);
    ck($bothWaiting, 'both competing reviews queued at the database lock');
} finally {
    $barrier->rollBack();
    $outcomes = [];
    $exitCodes = [];
    foreach ($workers as [$worker, $output]) {
        $outcomes[] = trim(stream_get_contents($output));
        fclose($output);
        $exitCodes[] = proc_close($worker);
    }
}
ck($exitCodes === [0, 0], 'both review workers exited successfully');
$winner = $outcomes[0] === 'conflict' ? $outcomes[1] : $outcomes[0];
ck(
    $outcomes === ['approve', 'conflict'] || $outcomes === ['conflict', 'reject'],
    'exactly one competing initial decision accepted',
);
$reviews = $s->q(
    'SELECT seq, decision FROM command.command_reviews WHERE recommendation_id=?',
    [$recommendation['recommendation']],
)->fetchAll(PDO::FETCH_ASSOC);
ck(
    count($reviews) === 1 && (int) $reviews[0]['seq'] === 1 && $reviews[0]['decision'] === $winner,
    'exactly one initial decision persisted',
);
echo "Concurrent independent review, competing decisions, single persisted outcome: PASS\n";
