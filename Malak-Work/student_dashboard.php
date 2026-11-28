
<?php
session_start();

if (!isset($_SESSION['student_id'])) {
    header('Location: student_login.php');
    exit;
}

require_once __DIR__ . '/database.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$studentId = $_SESSION['student_id'];
$studentName = $_SESSION['student_name'] ?? 'Student';
$studentEmail = $_SESSION['student_email'] ?? '';

/* GET ACTIVE SPECIALIZATIONS */
$stmt = $pdo->query(
    "SELECT id, code, name, description
     FROM specializations
     WHERE is_active = 1
     ORDER BY code"
);
$specializations = $stmt->fetchAll();

/* GET CRITERIA */
$stmt = $pdo->query(
    "SELECT id, name, criterion_type, weight
     FROM criteria
     ORDER BY id"
);
$criteria = $stmt->fetchAll();

/* GET THIS STUDENT'S EVALUATIONS */
$stmt = $pdo->prepare(
    "SELECT specialization_id, criterion_id, score
     FROM evaluations
     WHERE student_id = ?"
);
$stmt->execute([$studentId]);
$evaluations = $stmt->fetchAll();

/* ORGANIZE SCORES */
$scores = [];

foreach ($evaluations as $evaluation) {
    $scores[$evaluation['specialization_id']][$evaluation['criterion_id']]
        = (float)$evaluation['score'];
}

/* CHECK COMPLETE EVALUATIONS */
$complete = [];
$incomplete = [];

foreach ($specializations as $specialization) {
    $specId = $specialization['id'];
    $isComplete = count($criteria) > 0;

    foreach ($criteria as $criterion) {
        if (!isset($scores[$specId][$criterion['id']])) {
            $isComplete = false;
            break;
        }
    }

    if ($isComplete) {
        $complete[] = $specialization;
    } else {
        $incomplete[] = $specialization;
    }
}

/* CALCULATE WSM */
$results = [];
$totalWeight = 0;

foreach ($criteria as $criterion) {
    $totalWeight += (float)$criterion['weight'];
}

if ($totalWeight > 0 && count($complete) > 0) {

    foreach ($criteria as $criterion) {
        $criterionId = $criterion['id'];
        $values = [];

        foreach ($complete as $specialization) {
            $values[] = $scores[$specialization['id']][$criterionId];
        }

        $maxValue = max($values);
        $minValue = min($values);

        foreach ($complete as $specialization) {
            $specId = $specialization['id'];
            $score = $scores[$specId][$criterionId];

            if ($criterion['criterion_type'] === 'minimize') {
                $normalized = ($score != 0) ? $minValue / $score : 0;
            } else {
                $normalized = ($maxValue != 0) ? $score / $maxValue : 0;
            }

            $weight = (float)$criterion['weight'] / $totalWeight;

            if (!isset($results[$specId])) {
                $results[$specId] = [
                    'name' => $specialization['name'],
                    'code' => $specialization['code'],
                    'total' => 0
                ];
            }

            $results[$specId]['total'] += $normalized * $weight;
        }
    }

    /* SORT FROM HIGHEST TO LOWEST */
    uasort($results, function ($a, $b) {
        return $b['total'] <=> $a['total'];
    });

    /* ASSIGN RANKS AND HANDLE TIES */
    $rank = 0;
    $previousScore = null;
    $position = 0;

    foreach ($results as &$result) {
        $position++;

        if ($previousScore === null ||
            abs($result['total'] - $previousScore) > 0.000001) {
            $rank = $position;
        }

        $result['rank'] = $rank;
        $previousScore = $result['total'];
    }
    unset($result);
}

$recommendation = null;

if (!empty($results)) {
    $recommendation = reset($results);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        .header {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        h1 {
            margin: 0 0 8px;
        }

        .muted {
            color: #64748b;
        }

        .logout {
            background: #dc2626;
            color: white;
            text-decoration: none;
            padding: 11px 18px;
            border-radius: 7px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }

        .recommendation {
            border-left: 5px solid #16a34a;
        }

        .recommendation h2 {
            color: #15803d;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 14px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        th {
            background: #f8fafc;
        }

        .winner {
            color: #15803d;
            font-weight: bold;
        }

        .warning {
            background: #fff7ed;
            color: #9a3412;
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
        }

        @media (max-width: 650px) {
            body {
                padding: 12px;
            }

            .card {
                overflow-x: auto;
            }

            table {
                min-width: 550px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Student Dashboard</h1>
            <div class="muted">
                Welcome, <?= e($studentName) ?>
            </div>
            <div class="muted">
                <?= e($studentEmail) ?>
            </div>
        </div>

        <a href="student_logout.php" class="logout">Logout</a>
    </div>

    <div class="card">
        <h2>My Evaluation Results</h2>
        <p class="muted">
            Your specialization ranking is calculated using the
            Weighted Sum Model (WSM).
        </p>

        <?php if ($recommendation): ?>
            <div class="recommendation card">
                <h2>Recommended Specialization</h2>
                <h3>
                    <?= e($recommendation['code']) ?> -
                    <?= e($recommendation['name']) ?>
                </h3>
                <p>
                    Final Score:
                    <strong>
                        <?= number_format($recommendation['total'] * 100, 2) ?>%
                    </strong>
                </p>
            </div>
        <?php else: ?>
            <div class="warning">
                No complete evaluation is available yet.
                Please contact the administrator.
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Specialization Ranking</h2>

        <?php if (!empty($results)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Code</th>
                        <th>Specialization</th>
                        <th>WSM Score</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $result): ?>
                        <tr>
                            <td><?= e($result['rank']) ?></td>
                            <td><?= e($result['code']) ?></td>
                            <td><?= e($result['name']) ?></td>
                            <td>
                                <?= number_format($result['total'] * 100, 2) ?>%
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="muted">No ranking available yet.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Evaluation Status</h2>

        <p>
            Completed specializations:
            <strong><?= count($complete) ?></strong>
        </p>

        <p>
            Incomplete specializations:
            <strong><?= count($incomplete) ?></strong>
        </p>

        <?php if (!empty($incomplete)): ?>
            <div class="warning">
                Some specializations do not have all their evaluation
                scores yet. They are excluded from the ranking.
            </div>
        <?php endif; ?>
    </div>

</div>

</body>
</html>
