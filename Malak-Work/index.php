

<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/database.php';


$message = '';
$error = '';

/* =========================
   PROCESS FORMS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        
// ADD STUDENT
if (isset($_POST['add_student'])) {

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $academicYear = trim($_POST['academic_year'] ?? '');
    $password = $_POST['student_password'] ?? '';

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Enter a valid student name and email.');
    }

    if (strlen($password) < 8) {
        throw new Exception('Student password must contain at least 8 characters.');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO students
        (full_name, email, phone, academic_year, password_hash)
        VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->execute([
        $fullName,
        $email,
        $phone,
        $academicYear,
        $passwordHash
    ]);

    header('Location: index.php?tab=students&success=student');
    exit;
}


// ADD SPECIALIZATION
elseif (isset($_POST['add_specialization'])) {

    $code = strtoupper(trim($_POST['spec_code'] ?? ''));
    $name = trim($_POST['spec_name'] ?? '');
    $description = trim($_POST['spec_description'] ?? '');

    if ($code === '' || $name === '') {
        throw new Exception('Enter specialization code and name.');
    }

    // CHECK IF CODE ALREADY EXISTS
    $check = $pdo->prepare(
        "SELECT id FROM specializations WHERE UPPER(code) = ?"
    );
    $check->execute([$code]);

    if ($check->fetch()) {
        throw new Exception('This specialization code already exists. Please use another code.');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO specializations
        (code, name, description, is_active)
        VALUES (?, ?, ?, 1)"
    );

    $stmt->execute([$code, $name, $description]);

    header('Location: index.php?tab=specializations&success=specialization');
    exit;
}


        // ADD CRITERION
        elseif (isset($_POST['add_criterion'])) {
            $code = trim($_POST['criterion_code'] ?? '');
            $name = trim($_POST['criterion_name'] ?? '');
            $type = $_POST['criterion_type'] ?? '';
            $weight = (float)($_POST['weight'] ?? 0);
            $description = trim($_POST['criterion_description'] ?? '');

            if ($code === '' || $name === '' || !in_array($type, ['maximize', 'minimize'], true) || $weight <= 0) {
                throw new Exception('Enter valid criterion information.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO criteria (code, name, criterion_type, weight, description) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$code, $name, $type, $weight, $description]);
            header('Location: index.php?tab=criteria&success=criterion');
            exit;
        }

        // ADD OR UPDATE EVALUATION
        elseif (isset($_POST['add_evaluation'])) {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $specializationId = (int)($_POST['specialization_id'] ?? 0);
            $criterionId = (int)($_POST['criterion_id'] ?? 0);
            $score = (float)($_POST['score'] ?? 0);

            if ($studentId <= 0 || $specializationId <= 0 || $criterionId <= 0 || $score < 1 || $score > 10) {
                throw new Exception('Please enter valid evaluation information. Score must be between 1 and 10.');
            }

            $check = $pdo->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
            $check->execute([$studentId]);
            if (!$check->fetchColumn()) {
                throw new Exception('Selected student does not exist.');
            }

            $check = $pdo->prepare('SELECT COUNT(*) FROM specializations WHERE id = ? AND is_active = 1');
            $check->execute([$specializationId]);
            if (!$check->fetchColumn()) {
                throw new Exception('Selected specialization does not exist.');
            }

            $check = $pdo->prepare('SELECT COUNT(*) FROM criteria WHERE id = ?');
            $check->execute([$criterionId]);
            if (!$check->fetchColumn()) {
                throw new Exception('Selected criterion does not exist.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO evaluations (student_id, specialization_id, criterion_id, score)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE score = VALUES(score)
            ");
            $stmt->execute([$studentId, $specializationId, $criterionId, $score]);

            header('Location: index.php?tab=evaluations&success=evaluation');
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

/* GET EVALUATIONS */
$evaluationRows = $pdo->query("
    SELECT evaluations.id, students.full_name,
           specializations.name AS specialization_name,
           criteria.name AS criterion_name, evaluations.score
    FROM evaluations
    INNER JOIN students ON evaluations.student_id = students.id
    INNER JOIN specializations ON evaluations.specialization_id = specializations.id
    INNER JOIN criteria ON evaluations.criterion_id = criteria.id
    ORDER BY evaluations.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   SUCCESS MESSAGES
========================= */

$success = $_GET['success'] ?? '';

$successMessages = [
    'student' => 'Student added successfully!',
    'specialization' => 'Specialization added successfully!',
    'criterion' => 'Criterion added successfully!',
    'evaluation' => 'Evaluation saved successfully!'
];

if (isset($successMessages[$success])) {
    $message = $successMessages[$success];
}

/* =========================
   HELPER FUNCTION
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   GET DATA
========================= */

$students = $pdo->query(
    "SELECT * FROM students ORDER BY id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$specializations = $pdo->query(
    "SELECT * FROM specializations
     WHERE is_active = 1
     ORDER BY id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$criteria = $pdo->query(
    "SELECT * FROM criteria ORDER BY id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$evaluationsCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM evaluations"
)->fetchColumn();

$studentsCount = count($students);
$specializationsCount = count($specializations);
$criteriaCount = count($criteria);

$studentId = (int)($_GET['student_id'] ?? 0);
if ($studentId === 0 && !empty($students)) {
    $studentId = (int)$students[0]['id'];
}

$activeTab = $_GET['tab'] ?? 'dashboard';

$allowedTabs = [
    'dashboard',
    'students',
    'specializations',
    'criteria',
    'evaluations',
    'ranking'
];

if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'dashboard';
}

/* =========================
   WSM CALCULATION
========================= */

$ranking = [];
$incomplete = [];

if ($studentId > 0 && !empty($criteria) && !empty($specializations)) {

    $stmt = $pdo->prepare(
        "SELECT specialization_id, criterion_id, score
         FROM evaluations
         WHERE student_id = ?"
    );

    $stmt->execute([$studentId]);

    $allEvaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $evaluationMap = [];

    foreach ($allEvaluations as $ev) {
        $specId = (int)$ev['specialization_id'];
        $criterionId = (int)$ev['criterion_id'];

        $evaluationMap[$specId][$criterionId] = (float)$ev['score'];
    }

    $complete = [];

    foreach ($specializations as $spec) {
        $specId = (int)$spec['id'];
        $scores = [];
        $isComplete = true;

        foreach ($criteria as $criterion) {
            $criterionId = (int)$criterion['id'];

            if (!isset($evaluationMap[$specId][$criterionId])) {
                $isComplete = false;
                break;
            }

            $scores[$criterionId] = $evaluationMap[$specId][$criterionId];
        }

        if ($isComplete) {
            $complete[] = [
                'name' => $spec['name'],
                'scores' => $scores,
                'total' => 0
            ];
        } else {
            $incomplete[] = $spec['name'];
        }
    }

    // Calculate maximum and minimum values for each criterion
    $minMax = [];

    foreach ($criteria as $criterion) {
        $criterionId = (int)$criterion['id'];
        $values = [];

        foreach ($complete as $item) {
            $values[] = $item['scores'][$criterionId];
        }

        if (!empty($values)) {
            $minMax[$criterionId] = [
                'min' => min($values),
                'max' => max($values)
            ];
        }
    }

    // Calculate total weight
    $totalWeight = 0;

    foreach ($criteria as $criterion) {
        $totalWeight += (float)$criterion['weight'];
    }

    // Calculate normalized weighted scores
    if ($totalWeight > 0) {
        foreach ($complete as $index => $item) {
            $totalScore = 0;

            foreach ($criteria as $criterion) {
                $criterionId = (int)$criterion['id'];
                $score = $item['scores'][$criterionId];
                $weight = (float)$criterion['weight'] / $totalWeight;

                $min = $minMax[$criterionId]['min'];
                $max = $minMax[$criterionId]['max'];

                if ($criterion['criterion_type'] === 'maximize') {
                    $normalized = ($max > 0) ? $score / $max : 0;
                } else {
                    $normalized = ($score > 0) ? $min / $score : 0;
                }

                $totalScore += $normalized * $weight;
            }

            $complete[$index]['total'] = $totalScore;
        }

        // Sort from highest score to lowest
        usort($complete, function ($a, $b) {
            return $b['total'] <=> $a['total'];
        });

        // Assign ranking and identify ties
        $previousScore = null;
        $currentRank = 0;

        foreach ($complete as $index => $item) {
            if ($previousScore === null ||
                abs($item['total'] - $previousScore) > 0.000001) {
                $currentRank = $index + 1;
            }

            $complete[$index]['rank'] = $currentRank;
            $previousScore = $item['total'];
        }

        $ranking = $complete;
    }
}

$recommended = !empty($ranking) ? $ranking[0] : null;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Specialization DSS</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #263445;
        }

        .sidebar {
            width: 245px;
            min-height: 100vh;
            background: #172b4d;
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            padding: 25px 15px;
        }

        .logo {
            font-size: 22px;
            font-weight: bold;
            padding: 10px;
            margin-bottom: 35px;
        }

        .logo span {
            color: #55a6ff;
        }

        .nav-title {
            font-size: 11px;
            color: #9aabc2;
            margin: 20px 10px 10px;
            text-transform: uppercase;
        }

        .nav-link {
            display: block;
            color: #dce6f3;
            text-decoration: none;
            padding: 13px 12px;
            border-radius: 7px;
            margin-bottom: 5px;
            font-size: 14px;
            transition: 0.2s;
        }

        .nav-link:hover,
        .nav-link.active {
            background: #28558a;
            color: white;
        }

        .main {
            margin-left: 245px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            gap: 15px;
        }

        .topbar h1 {
            font-size: 25px;
            color: #172b4d;
        }

        .subtitle {
            color: #7b8797;
            font-size: 13px;
            margin-top: 6px;
        }

        .card {
            background: white;
            padding: 23px;
            border-radius: 10px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.05);
            margin-bottom: 22px;
        }

        .card h2 {
            font-size: 18px;
            color: #172b4d;
            margin-bottom: 20px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.05);
        }

        .stat-card p {
            color: #7b8797;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h3 {
            font-size: 28px;
            color: #172b4d;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 17px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
            color: #455468;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #dce2ea;
            border-radius: 6px;
            font-size: 14px;
            background: white;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #347fc2;
        }

        textarea {
            resize: vertical;
            min-height: 85px;
        }

        .btn {
            border: none;
            background: #2878bd;
            color: white;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background: #1d609a;
        }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        th {
            background: #f3f6fa;
            color: #526176;
            text-align: left;
            padding: 13px;
            font-weight: bold;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #edf0f4;
        }

        .success {
            background: #e5f7ed;
            color: #167344;
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .error {
            background: #fdeaea;
            color: #b42318;
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            background: #e7f1fc;
            color: #2369a5;
        }

        .recommendation {
            background: #eaf4ff;
            border-left: 4px solid #2878bd;
            padding: 20px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .recommendation h3 {
            color: #175b94;
            margin-bottom: 8px;
        }

        .empty {
            color: #8793a3;
            text-align: center;
            padding: 25px;
        }

        @media (max-width: 900px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {
            .sidebar {
                position: relative;
                width: 100%;
                min-height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .form-grid,
            .stats {
                grid-template-columns: 1fr;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="logo">Specialization <span>DSS</span></div>

        <div class="nav-title">Main Menu</div>

        <a href="index.php?tab=dashboard"
           class="nav-link <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
            Dashboard
        </a>

        <a href="index.php?tab=students"
           class="nav-link <?= $activeTab === 'students' ? 'active' : '' ?>">
            Students
        </a>

        <a href="index.php?tab=specializations"
           class="nav-link <?= $activeTab === 'specializations' ? 'active' : '' ?>">
            Specializations
        </a>

        <a href="index.php?tab=criteria"
           class="nav-link <?= $activeTab === 'criteria' ? 'active' : '' ?>">
            Criteria
        </a>

        <a href="index.php?tab=evaluations"
           class="nav-link <?= $activeTab === 'evaluations' ? 'active' : '' ?>">
            Evaluations
        </a>

        <a href="index.php?tab=ranking"
           class="nav-link <?= $activeTab === 'ranking' ? 'active' : '' ?>">
            Ranking & Recommendation
        </a>
        <a href="logout.php" class="nav-link nav-li">
    🚪 Logout
</a>
    </div>

    <div class="main">

        <div class="topbar">
            <div>
                <h1>
                    <?php
                    $titles = [
                        'dashboard' => 'Dashboard',
                        'students' => 'Students Management',
                        'specializations' => 'Specializations Management',
                        'criteria' => 'Criteria Management',
                        'evaluations' => 'Evaluations Management',
                        'ranking' => 'Ranking & Recommendation'
                    ];
                    echo e($titles[$activeTab]);
                    ?>
                </h1>

                <p class="subtitle">
                    Decision Support System for University Specialization Selection
                </p>
            </div>
        </div>

        <?php if ($message !== ''): ?>
            <div class="success"><?= e($message) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($activeTab === 'dashboard'): ?>

            <div class="stats">
                <div class="stat-card">
                    <p>Total Students</p>
                    <h3><?= $studentsCount ?></h3>
                </div>

                <div class="stat-card">
                    <p>Specializations</p>
                    <h3><?= $specializationsCount ?></h3>
                </div>

                <div class="stat-card">
                    <p>Criteria</p>
                    <h3><?= $criteriaCount ?></h3>
                </div>

                <div class="stat-card">
                    <p>Evaluations</p>
                    <h3><?= $evaluationsCount ?></h3>
                </div>
            </div>

            <div class="card">
                <h2>System Overview</h2>

                <p>
                    This Decision Support System helps students select the
                    most suitable university specialization using the
                    Weighted Sum Model (WSM).
                </p>

                <br>

                <p>
                    The system evaluates different specializations according
                    to academic performance, personal interest and career
                    opportunities.
                </p>
            </div>

            <div class="card">
                <h2>Available Specializations</h2>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Specialization</th>
                                <th>Description</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($specializations)): ?>
                                <tr>
                                    <td colspan="3" class="empty">
                                        No specializations available.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($specializations as $spec): ?>
                                    <tr>
                                        <td><?= e($spec['code']) ?></td>
                                        <td><?= e($spec['name']) ?></td>
                                        <td><?= e($spec['description'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'students'): ?>

            <div class="card">
                <h2>Add New Student</h2>

                <form method="POST">
                    <div class="form-grid">

                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="full_name"
                                   placeholder="Enter full name" required>
                        </div>

                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email"
                                   placeholder="Enter email address" required>
                        </div>

                        <div class="form-group">
                            <label>Phone</label>
                            <input type="text" name="phone"
                                   placeholder="Enter phone number">
                        </div> 
                        <div class="form-group">
    <label>Student Password</label>
    <input type="password"
           name="student_password"
           placeholder="Minimum 8 characters"
           minlength="8"
           required>
</div>

                        <div class="form-group">
                            <label>Academic Year</label>
                            <input type="text" name="academic_year"
                                   placeholder="Example: 2026-2027">
                        </div>

                    </div>

                    <button type="submit" name="add_student" class="btn">
                        Add Student
                    </button>
                </form>
            </div>

            <div class="card">
                <h2>Students List</h2>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Academic Year</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr>
                                    <td colspan="5" class="empty">
                                        No students found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td><?= (int)$student['id'] ?></td>
                                        <td><?= e($student['full_name']) ?></td>
                                        <td><?= e($student['email']) ?></td>
                                        <td><?= e($student['phone'] ?? '') ?></td>
                                        <td><?= e($student['academic_year'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        

        <?php elseif ($activeTab === 'specializations'): ?>

            <div class="card">
                <h2>Add New Specialization</h2>

                <form method="POST">
                    <div class="form-grid">

                        <div class="form-group">
                            <label>Specialization Code</label>
                            <input type="text" name="spec_code"
                                   placeholder="Example: P1" required>
                        </div>

                        <div class="form-group">
                            <label>Specialization Name</label>
                            <input type="text" name="spec_name"
                                   placeholder="Enter specialization name" required>
                        </div>

                    </div>

                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="spec_description"
                                  placeholder="Enter description"></textarea>
                    </div>

                    <button type="submit" name="add_specialization" class="btn">
                        Add Specialization
                    </button>
                </form>
            </div>

            <div class="card">
                <h2>Specializations List</h2>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Description</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($specializations)): ?>
                                <tr>
                                    <td colspan="4" class="empty">
                                        No specializations found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($specializations as $spec): ?>
                                    <tr>
                                        <td><?= (int)$spec['id'] ?></td>
                                        <td><?= e($spec['code']) ?></td>
                                        <td><?= e($spec['name']) ?></td>
                                        <td><?= e($spec['description'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'criteria'): ?>

            <div class="card">
                <h2>Add New Criterion</h2>

                <form method="POST">
                    <div class="form-grid">

                        <div class="form-group">
                            <label>Criterion Code</label>
                            <input type="text" name="criterion_code"
                                   placeholder="Example: C1" required>
                        </div>

                        <div class="form-group">
                            <label>Criterion Name</label>
                            <input type="text" name="criterion_name"
                                   placeholder="Enter criterion name" required>
                        </div>

                        <div class="form-group">
                            <label>Criterion Type</label>
                            <select name="criterion_type" required>
                                <option value="">Select type</option>
                                <option value="maximize">Maximize</option>
                                <option value="minimize">Minimize</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Weight</label>
                            <input type="number" name="weight"
                                   min="0.01" max="1" step="0.01"
                                   placeholder="Example: 0.20" required>
                        </div>

                    </div>

                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="criterion_description"
                                  placeholder="Enter criterion description"></textarea>
                    </div>

                    <button type="submit" name="add_criterion" class="btn">
                        Add Criterion
                    </button>
                </form>
            </div>

            <div class="card">
                <h2>Criteria List</h2>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Weight</th>
                                <th>Description</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($criteria)): ?>
                                <tr>
                                    <td colspan="6" class="empty">
                                        No criteria found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($criteria as $criterion): ?>
                                    <tr>
                                        <td><?= (int)$criterion['id'] ?></td>
                                        <td><?= e($criterion['code']) ?></td>
                                        <td><?= e($criterion['name']) ?></td>
                                        <td>
                                            <span class="badge">
                                                <?= e(ucfirst($criterion['criterion_type'])) ?>
                                            </span>
                                        </td>
                                        <td><?= number_format((float)$criterion['weight'], 2) ?></td>
                                        <td><?= e($criterion['description'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'evaluations'): ?>

            <div class="card">
                <h2>Add New Evaluation</h2>

                <form method="POST">

                    <div class="form-grid">

                        <div class="form-group">
                            <label>Student</label>
                            <select name="student_id" required>
                                <option value="">Select Student</option>

                                <?php foreach ($students as $student): ?>
                                    <option value="<?= (int)$student['id'] ?>">
                                        <?= e($student['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="form-group">
                            <label>Specialization</label>
                            <select name="specialization_id" required>
                                <option value="">Select Specialization</option>

                                <?php foreach ($specializations as $spec): ?>
                                    <option value="<?= (int)$spec['id'] ?>">
                                        <?= e($spec['name']) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="form-group">
                            <label>Criterion</label>
                            <select name="criterion_id" required>
                                <option value="">Select Criterion</option>

                                <?php foreach ($criteria as $criterion): ?>
                                    <option value="<?= (int)$criterion['id'] ?>">
                                        <?= e($criterion['name']) ?>
                                        (Weight: <?= number_format((float)$criterion['weight'], 2) ?>)
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="form-group">
                            <label>Score (1 - 10)</label>
                            <input type="number" name="score"
                                   min="1" max="10" step="0.01"
                                   placeholder="Enter score" required>
                        </div>

                    </div>

                    <button type="submit" name="add_evaluation" class="btn">
                        Save Evaluation
                    </button>

                </form>
            </div>

            <div class="card">
                <h2>Evaluations List</h2>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Student</th>
                                <th>Specialization</th>
                                <th>Criterion</th>
                                <th>Score</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($evaluationRows)): ?>
                                <tr>
                                    <td colspan="5" class="empty">
                                        No evaluations found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($evaluationRows as $evaluation): ?>
                                    <tr>
                                        <td><?= (int)$evaluation['id'] ?></td>
                                        <td><?= e($evaluation['full_name']) ?></td>
                                        <td><?= e($evaluation['specialization_name']) ?></td>
                                        <td><?= e($evaluation['criterion_name']) ?></td>
                                        <td><?= number_format((float)$evaluation['score'], 2) ?>/10</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php endif; ?>

        <?php if ($activeTab === 'ranking'): ?>

            <div class="card">
                <h2>Select Student</h2>

                <form method="GET">
                    <input type="hidden" name="tab" value="ranking">

                    <div class="form-group">
                        <label>Choose Student</label>

                        <select name="student_id" onchange="this.form.submit()">
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int)$student['id'] ?>"
                                    <?= $studentId === (int)$student['id'] ? 'selected' : '' ?>>
                                    <?= e($student['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

            <?php if (empty($students)): ?>

                <div class="card">
                    <p class="empty">Add a student first to calculate rankings.</p>
                </div>

            <?php elseif (empty($criteria) || empty($specializations)): ?>

                <div class="card">
                    <p class="empty">
                        Add specializations and criteria before calculating rankings.
                    </p>
                </div>

            <?php elseif (empty($ranking)): ?>

                <div class="card">
                    <h2>Ranking Results</h2>
                    <p class="empty">
                        No complete evaluations found for this student.
                        Please evaluate all criteria for at least one specialization.
                    </p>
                </div>

            <?php else: ?>

                <?php if ($recommended !== null): ?>
                    <div class="recommendation">
                        <h3>Recommended Specialization</h3>

                        <h2><?= e($recommended['name']) ?></h2>

                        <p>
                            This specialization has the highest WSM score:
                            <strong>
                                <?= number_format($recommended['total'], 4) ?>
                            </strong>
                        </p>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <h2>WSM Ranking Results</h2>

                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>Specialization</th>
                                    <th>WSM Score</th>
                                    <th>Result</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($ranking as $item): ?>
                                    <tr>
                                        <td><?= (int)$item['rank'] ?></td>

                                        <td><?= e($item['name']) ?></td>

                                        <td>
                                            <?= number_format($item['total'], 4) ?>
                                        </td>

                                        <td>
                                            <?php if ($item['rank'] === 1): ?>
                                                <span class="badge">Recommended</span>
                                            <?php else: ?>
                                                <span class="badge">Alternative</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card">
                    <h2>Ranking Analysis</h2>

                    <p>
                        The Weighted Sum Model calculates the score of each
                        specialization using normalized criterion values
                        multiplied by their normalized weights.
                    </p>

                    <br>

                    <p>
                        Higher WSM scores indicate better alternatives.
                        The alternative with the highest score is recommended.
                    </p>

                    <br>

                    <p>
                        <strong>Number of complete alternatives:</strong>
                        <?= count($ranking) ?>
                    </p>

                    <p>
                        <strong>Number of incomplete alternatives:</strong>
                        <?= count($incomplete) ?>
                    </p>
                </div>

                <?php if (!empty($incomplete)): ?>
                    <div class="card">
                        <h2>Incomplete Evaluations</h2>

                        <p>
                            The following specializations do not have
                            evaluations for all criteria:
                        </p>

                        <br>

                        <ul style="padding-left: 25px;">
                            <?php foreach ($incomplete as $name): ?>
                                <li><?= e($name) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php
                $hasTie = false;

                for ($i = 1; $i < count($ranking); $i++) {
                    if (abs($ranking[$i]['total'] - $ranking[$i - 1]['total']) <= 0.000001) {
                        $hasTie = true;
                        break;
                    }
                }
                ?>

                <?php if ($hasTie): ?>
                    <div class="card">
                        <h2>Ranking Note</h2>
                        <p>
                            A tie has been detected between alternatives
                            with equal WSM scores.
                        </p>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

        <?php endif; ?>

    </div>

</body>
</html>
