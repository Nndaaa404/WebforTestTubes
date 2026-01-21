<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

try {
    require_once __DIR__ . '/config.php';
} catch (Exception $e) {
    die('Error loading config: ' . htmlspecialchars($e->getMessage()));
}

// Initialize variables
$connection_status = null;
$test_results = array();
$table_data = array();
$data_overview = array();
$database_info = array();
$action = $_POST['action'] ?? '';

// Auto-check connection status on page load
try {
    $db_result = getDBConnection($db_config);
    if (isset($db_result['error'])) {
        $connection_status = array(
            'success' => false,
            'message' => 'Koneksi Database Gagal',
            'error' => $db_result['error']
        );
    } else {
        $conn = $db_result['connection'];
        $connection_status = array(
            'success' => true,
            'message' => 'Koneksi Database Berhasil!',
            'server_info' => $conn->server_info,
            'client_info' => $conn->client_info
        );

        // Get data overview - safe when table is missing
        $data_overview = array(
            'total_data' => 0,
            'latest_data' => 'N/A'
        );

        $table_exists = $conn->query("SHOW TABLES LIKE 'test_data'");
        $has_test_table = $table_exists && $table_exists->num_rows > 0;

        if ($has_test_table) {
            $result = $conn->query("SELECT COUNT(*) as total_data, MAX(created_at) as latest_data FROM test_data");
            if ($result) {
                $row = $result->fetch_assoc();
                $data_overview['total_data'] = $row['total_data'] ?? 0;
                $data_overview['latest_data'] = $row['latest_data'] ?? 'N/A';
            }
        }

        // Get database information
        $db_name = $db_config['name'];
        $result = $conn->query("SELECT table_schema, SUM(data_length + index_length) / 1024 / 1024 as size_mb FROM information_schema.TABLES WHERE table_schema = '$db_name' GROUP BY table_schema");
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $database_info['size'] = number_format($row['size_mb'] ?? 0, 2);
        }

        $result = $conn->query("SELECT COUNT(*) as table_count FROM information_schema.TABLES WHERE table_schema = '$db_name'");
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $database_info['table_count'] = $row['table_count'] ?? 0;
        }

        $result = $conn->query("SELECT @@character_set_database as charset, @@collation_database as collation");
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $database_info['charset'] = $row['charset'] ?? 'N/A';
            $database_info['collation'] = $row['collation'] ?? 'N/A';
        }

        $database_info['name'] = $db_name;
        $database_info['host'] = $db_config['host'];
        $database_info['port'] = $db_config['port'] ?? 3306;

        $conn->close();
    }
} catch (Exception $e) {
    $connection_status = array(
        'success' => false,
        'message' => 'Error pada inisialisasi database',
        'error' => htmlspecialchars($e->getMessage())
    );
}

// CRUD Operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db_result = getDBConnection($db_config);

        if (isset($db_result['error'])) {
            $test_results[] = '✗ Koneksi Database Gagal: ' . $db_result['error'];
        } else {
            $conn = $db_result['connection'];

            try {
                // CREATE - Insert Data
                if ($action === 'create') {
                    $nama = isset($_POST['nama']) && !empty($_POST['nama']) ? trim($_POST['nama']) : null;
                    $email = isset($_POST['email']) && !empty($_POST['email']) ? trim($_POST['email']) : null;

                    if (!$nama || !$email) {
                        $test_results[] = '✗ Nama dan Email harus diisi';
                    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $test_results[] = '✗ Format email tidak valid';
                    } else {
                        $nama = $conn->real_escape_string($nama);
                        $email = $conn->real_escape_string($email);

                        $sql = "INSERT INTO test_data (nama, email) VALUES ('$nama', '$email')";

                        if ($conn->query($sql) === TRUE) {
                            $test_results[] = '✓ Data berhasil ditambahkan (ID: ' . $conn->insert_id . ')';
                        } else {
                            $test_results[] = '✗ Error insert: ' . $conn->error;
                        }
                    }
                }

                // READ - Get all data
                elseif ($action === 'read') {
                    $result = $conn->query("SELECT * FROM test_data ORDER BY id ASC LIMIT 10");

                    if (!$result) {
                        $test_results[] = '✗ Tabel test_data tidak ditemukan. Buat tabel terlebih dahulu.';
                    } elseif ($result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $table_data[] = $row;
                        }
                        $test_results[] = '✓ Data berhasil dibaca (' . count($table_data) . ' baris)';
                    } else {
                        $test_results[] = 'ℹ Tabel kosong, belum ada data.';
                    }
                    $result->close();
                }

                // UPDATE - Update Data
                elseif ($action === 'update') {
                    $id = isset($_POST['id']) ? (int)$_POST['id'] : null;
                    $nama = isset($_POST['nama']) && !empty($_POST['nama']) ? trim($_POST['nama']) : null;
                    $email = isset($_POST['email']) && !empty($_POST['email']) ? trim($_POST['email']) : null;

                    if (!$id || !$nama || !$email) {
                        $test_results[] = '✗ ID, Nama dan Email harus diisi';
                    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $test_results[] = '✗ Format email tidak valid';
                    } else {
                        $nama = $conn->real_escape_string($nama);
                        $email = $conn->real_escape_string($email);

                        $sql = "UPDATE test_data SET nama='$nama', email='$email' WHERE id=$id";

                        if ($conn->query($sql) === TRUE) {
                            if ($conn->affected_rows > 0) {
                                $test_results[] = '✓ Data berhasil diupdate';
                            } else {
                                $test_results[] = 'ℹ Tidak ada data dengan ID tersebut';
                            }
                        } else {
                            $test_results[] = '✗ Error update: ' . $conn->error;
                        }
                    }
                }

                // DELETE - Delete Data
                elseif ($action === 'delete') {
                    $id = isset($_POST['id']) ? (int)$_POST['id'] : null;

                    if (!$id) {
                        $test_results[] = '✗ ID harus diisi';
                    } else {
                        $sql = "DELETE FROM test_data WHERE id=$id";

                        if ($conn->query($sql) === TRUE) {
                            if ($conn->affected_rows > 0) {
                                $test_results[] = '✓ Data berhasil dihapus';
                            } else {
                                $test_results[] = 'ℹ Tidak ada data dengan ID tersebut';
                            }
                        } else {
                            $test_results[] = '✗ Error delete: ' . $conn->error;
                        }
                    }
                }

                // CREATE TABLE
                elseif ($action === 'create_table') {
                    $sql = "CREATE TABLE IF NOT EXISTS test_data (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    nama VARCHAR(100) NOT NULL,
                    email VARCHAR(100),
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )";

                    if ($conn->query($sql) === TRUE) {
                        $test_results[] = '✓ Tabel test_data berhasil dibuat/ada';
                    } else {
                        $test_results[] = '✗ Error membuat tabel: ' . $conn->error;
                    }
                }
            } catch (Exception $e) {
                $test_results[] = '✗ Error: ' . $e->getMessage();
            } finally {
                if ($conn) {
                    $conn->close();
                }
            }
        }
    } catch (Exception $e) {
        $test_results[] = '✗ Fatal Error: ' . htmlspecialchars($e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Web Testing Server - CRUD Database</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        header {
            background: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        h1 {
            color: #333;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #666;
            font-size: 14px;
        }

        .row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .card h2 {
            color: #667eea;
            font-size: 18px;
            margin-bottom: 20px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            color: #333;
            font-size: 14px;
            margin-bottom: 5px;
            font-weight: 500;
        }

        input[type="text"],
        input[type="email"],
        input[type="number"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 5px rgba(102, 126, 234, 0.3);
        }

        button {
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5568d3;
            transform: translateY(-2px);
        }

        .btn-info {
            background: #4299e1;
            color: white;
        }

        .btn-info:hover {
            background: #3182ce;
        }

        .btn-danger {
            background: linear-gradient(135deg, #f56565 0%, #e53e3e 100%);
            color: white;
            padding: 6px 12px;
            font-size: 11px;
            width: auto;
            border-radius: 5px;
            font-weight: 600;
            box-shadow: 0 2px 4px rgba(245, 101, 101, 0.3);
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-danger:hover {
            background: linear-gradient(135deg, #e53e3e 0%, #c53030 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(245, 101, 101, 0.4);
        }

        .btn-danger:active {
            transform: translateY(0);
        }

        .status {
            margin-top: 20px;
            padding: 15px;
            border-radius: 5px;
            font-size: 14px;
        }

        .status.success {
            background: #c6f6d5;
            border-left: 4px solid #48bb78;
            color: #22543d;
        }

        .status.error {
            background: #fed7d7;
            border-left: 4px solid #f56565;
            color: #742a2a;
        }

        .results-list {
            list-style: none;
            background: #f7fafc;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
        }

        .results-list li {
            padding: 8px 0;
            border-bottom: 1px solid #e2e8f0;
            font-size: 14px;
        }

        .results-list li:last-child {
            border-bottom: none;
        }

        table {
            width: 100%;
            margin-top: 20px;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 14px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border-radius: 8px;
            overflow: hidden;
        }

        table thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        table thead th {
            padding: 16px 12px;
            text-align: left;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.5px;
            border: none;
        }

        table thead th:first-child {
            border-top-left-radius: 8px;
        }

        table thead th:last-child {
            border-top-right-radius: 8px;
            text-align: center;
        }

        table tbody td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            background: white;
            vertical-align: middle;
        }

        table tbody td:last-child {
            text-align: center;
        }

        table tbody tr:last-child td {
            border-bottom: none;
        }

        table tbody tr:last-child td:first-child {
            border-bottom-left-radius: 8px;
        }

        table tbody tr:last-child td:last-child {
            border-bottom-right-radius: 8px;
        }

        table tbody tr {
            transition: all 0.2s ease;
        }

        table tbody tr:hover {
            background: #f7fafc;
            transform: scale(1.01);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        table tbody tr:hover td {
            background: #f7fafc;
        }

        /* ID Column */
        table td:first-child {
            font-weight: 600;
            color: #667eea;
            width: 50px;
            text-align: center;
        }

        /* Nama Column */
        table td:nth-child(2) {
            font-weight: 500;
            color: #2d3748;
            width: auto;
        }

        /* Email Column */
        table td:nth-child(3) {
            color: #4a5568;
            font-size: 13px;
            width: auto;
        }

        /* Created At Column */
        table td:nth-child(4) {
            color: #718096;
            font-size: 12px;
            white-space: nowrap;
            width: 180px;
        }

        /* Action Column */
        table td:nth-child(5) {
            width: auto;
            display: flex;
            gap: 4px;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            padding: 12px 8px;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        .full-width-row {
            grid-template-columns: 1fr !important;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .server-info {
            background: #f7fafc;
            padding: 15px;
            border-radius: 5px;
            font-size: 13px;
            line-height: 1.8;
        }

        .server-info strong {
            color: #667eea;
        }

        .config-info {
            background: #edf2f7;
            padding: 12px;
            border-radius: 5px;
            font-size: 12px;
            margin-top: 15px;
            border-left: 4px solid #667eea;
        }

        .database-info {
            background: #f7fafc;
            padding: 15px;
            border-radius: 5px;
            font-size: 13px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: #667eea;
            flex: 0 0 45%;
        }

        .info-value {
            color: #2d3748;
            text-align: right;
            flex: 0 0 55%;
            word-break: break-word;
        }

        @media (max-width: 768px) {
            .row {
                grid-template-columns: 1fr;
            }
        }

        /* Modal Notification */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal.show {
            display: flex;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 12px;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #667eea;
        }

        .modal-header h3 {
            color: #667eea;
            font-size: 20px;
            margin: 0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 28px;
            color: #999;
            cursor: pointer;
            padding: 0;
            width: auto;
            line-height: 1;
            transition: color 0.3s;
        }

        .modal-close:hover {
            color: #333;
            transform: none;
        }

        .modal-body {
            max-height: 400px;
            overflow-y: auto;
        }

        .modal-body ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .modal-body li {
            padding: 12px 15px;
            margin-bottom: 8px;
            border-radius: 6px;
            font-size: 14px;
            background: #f7fafc;
            border-left: 3px solid #667eea;
        }

        .modal-body li:last-child {
            margin-bottom: 0;
        }

        .modal-footer {
            margin-top: 20px;
            text-align: right;
        }

        .btn-close {
            background: #667eea;
            color: white;
            padding: 10px 24px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            width: auto;
        }

        .btn-close:hover {
            background: #5568d3;
            transform: translateY(-2px);
        }

        .btn-edit {
            background: linear-gradient(135deg, #ed8936 0%, #dd6b20 100%);
            color: white;
            padding: 6px 12px;
            font-size: 11px;
            width: auto;
            border-radius: 5px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(237, 137, 54, 0.3);
            transition: all 0.3s ease;
            white-space: nowrap;
        }

        .btn-edit:hover {
            background: linear-gradient(135deg, #dd6b20 0%, #c05621 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(237, 137, 54, 0.4);
        }

        .overview-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .overview-card {
            display: flex;
            align-items: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 10px;
            color: white;
            box-shadow: 0 4px 6px rgba(102, 126, 234, 0.2);
            transition: all 0.3s ease;
        }

        .overview-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(102, 126, 234, 0.3);
        }

        .overview-icon {
            font-size: 32px;
            margin-right: 15px;
            min-width: 50px;
            text-align: center;
        }

        .overview-content {
            flex: 1;
        }

        .overview-label {
            font-size: 12px;
            opacity: 0.9;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .overview-value {
            font-size: 24px;
            font-weight: 700;
            color: white;
        }

        @media (max-width: 768px) {
            .overview-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <header>
            <h1>🧪 Web Testing Server - CRUD Database</h1>
            <p class="subtitle">Platform untuk testing Web Server dan Database Server di Azure dengan CRUD Operations</p>
            <div class="config-info">
                <strong>📍 Konfigurasi Database:</strong><br>
                Host: <code><?php echo htmlspecialchars($db_config['host']); ?></code><br>
                User: <code><?php echo htmlspecialchars($db_config['user']); ?></code><br>
                Password: <code><?php echo str_repeat('*', min(strlen($db_config['pass']), 8)); ?></code><br>
                Database: <code><?php echo htmlspecialchars($db_config['name']); ?></code>
            </div>
        </header>

        <div class="row">
            <!-- Connection Status & Setup -->
            <div class="card">
                <h2>🔗 Status Koneksi Database</h2>

                <?php if ($connection_status): ?>
                    <div class="status <?php echo $connection_status['success'] ? 'success' : 'error'; ?>">
                        <strong><?php echo $connection_status['success'] ? '✓' : '✗'; ?> <?php echo $connection_status['message']; ?></strong>
                        <?php if ($connection_status['success']): ?>
                            <div style="margin-top: 10px; font-size: 12px;">
                                <div>Server: <?php echo $connection_status['server_info']; ?></div>
                                <div>Client: <?php echo $connection_status['client_info']; ?></div>
                            </div>
                        <?php else: ?>
                            <div style="margin-top: 10px; font-size: 12px; color: #742a2a;">
                                Error: <?php echo htmlspecialchars($connection_status['error']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" style="margin-top: 15px;">
                    <button type="submit" name="action" value="create_table" class="btn-info">📋 Buat Tabel</button>
                </form>
            </div>

            <!-- Server Information -->
            <div class="card">
                <h2>📊 Informasi Server</h2>
                <div class="server-info">
                    <div><strong>PHP Version:</strong> <?php echo phpversion(); ?></div>
                    <div><strong>Server Software:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'N/A'; ?></div>
                    <div><strong>Server Hostname:</strong> <?php echo gethostname(); ?></div>
                    <div><strong>Server IP:</strong> <?php echo $_SERVER['SERVER_ADDR'] ?? 'N/A'; ?></div>
                    <div><strong>Current Time:</strong> <?php echo date('Y-m-d H:i:s'); ?></div>
                </div>
            </div>
        </div>

        <!-- Data Overview -->
        <div class="row full-width-row">
            <div class="card full-width">
                <h2>📈 Overview Data</h2>
                <div class="overview-container">
                    <div class="overview-card">
                        <div class="overview-icon">👥</div>
                        <div class="overview-content">
                            <div class="overview-label">Total Data User</div>
                            <div class="overview-value"><?php echo $data_overview['total_data'] ?? 0; ?></div>
                        </div>
                    </div>
                    <div class="overview-card">
                        <div class="overview-icon">📅</div>
                        <div class="overview-content">
                            <div class="overview-label">Data Terbaru</div>
                            <div class="overview-value" style="font-size: 12px;"><?php echo $data_overview['latest_data'] !== 'N/A' ? date('d M Y H:i', strtotime($data_overview['latest_data'])) : 'N/A'; ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- CREATE - Add New Data -->
        <div class="row">
            <div class="card">
                <h2>➕ Tambah Data (CREATE)</h2>
                <form method="POST">
                    <div class="form-group">
                        <label>Nama:</label>
                        <input type="text" name="nama" placeholder="Masukkan nama" required>
                    </div>

                    <div class="form-group">
                        <label>Email:</label>
                        <input type="email" name="email" placeholder="Masukkan email" required>
                    </div>

                    <button type="submit" name="action" value="create" class="btn-primary">💾 Tambah Data</button>
                </form>
            </div>

            <!-- Database Information -->
            <div class="card">
                <h2>📊 Informasi Database</h2>
                <div class="database-info">
                    <div class="info-row">
                        <span class="info-label">🏢 Database Name:</span>
                        <span class="info-value"><?php echo htmlspecialchars($database_info['name'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">🌐 Host:</span>
                        <span class="info-value"><?php echo htmlspecialchars($database_info['host'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">🔌 Port:</span>
                        <span class="info-value"><?php echo htmlspecialchars($database_info['port'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">📦 Tables:</span>
                        <span class="info-value"><?php echo $database_info['table_count'] ?? 0; ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">💾 Size:</span>
                        <span class="info-value"><?php echo $database_info['size'] ?? '0.00'; ?> MB</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">🔤 Charset:</span>
                        <span class="info-value"><?php echo htmlspecialchars($database_info['charset'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">🔡 Collation:</span>
                        <span class="info-value"><?php echo htmlspecialchars($database_info['collation'] ?? 'N/A'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- READ - View Data & DELETE -->
        <div class="row">
            <div class="card full-width">
                <h2>📖 Tampilkan Data (READ)</h2>
                <form method="POST">
                    <button type="submit" name="action" value="read" class="btn-info">📂 Muat Data</button>
                </form>
            </div>
        </div>

        <!-- Modal Notification -->
        <div id="resultModal" class="modal <?php echo !empty($test_results) ? 'show' : ''; ?>">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>📝 Hasil Operasi</h3>
                    <button class="modal-close" onclick="closeModal()">&times;</button>
                </div>
                <div class="modal-body">
                    <ul>
                        <?php if (!empty($test_results)): ?>
                            <?php foreach ($test_results as $result): ?>
                                <li><?php echo htmlspecialchars($result); ?></li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="modal-footer">
                    <button class="btn-close" onclick="closeModal()">Tutup</button>
                </div>
            </div>
        </div>

        <script>
            function closeModal() {
                document.getElementById('resultModal').classList.remove('show');
            }

            // Close modal when clicking outside
            document.getElementById('resultModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal();
                }
            });

            // Close modal with ESC key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeModal();
                }
            });
        </script>

        <!-- Data Table -->
        <?php if (!empty($table_data)): ?>
            <div class="card full-width">
                <h2>📊 Data dalam Database</h2>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nama</th>
                                <th>Email</th>
                                <th>Dibuat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($table_data as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['id']); ?></td>
                                    <td><?php echo htmlspecialchars($row['nama']); ?></td>
                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                                    <td>
                                        <button class="btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($row)); ?>)">✏️ Edit</button>
                                        <form method="POST" style="display: none;" id="deleteForm<?php echo $row['id']; ?>">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <input type="hidden" name="action" value="delete">
                                        </form>
                                        <button type="button" class="btn-danger" onclick="if(confirm('Hapus data ini?')) document.getElementById('deleteForm<?php echo $row['id']; ?>').submit();">🗑️ Hapus</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Modal UPDATE -->
        <div id="updateModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>✏️ Edit Data (UPDATE)</h3>
                    <button class="modal-close" onclick="closeUpdateModal()">&times;</button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="form-group">
                            <label>ID:</label>
                            <input type="number" id="editId" name="id" readonly style="background: #f0f0f0; cursor: not-allowed;">
                        </div>
                        <div class="form-group">
                            <label>Nama:</label>
                            <input type="text" id="editNama" name="nama" placeholder="Masukkan nama" required>
                        </div>
                        <div class="form-group">
                            <label>Email:</label>
                            <input type="email" id="editEmail" name="email" placeholder="Masukkan email" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-close" onclick="closeUpdateModal()" style="margin-right: 10px; background: #999;">Batal</button>
                        <button type="submit" name="action" value="update" class="btn-close">💾 Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openEditModal(row) {
                document.getElementById('editId').value = row.id;
                document.getElementById('editNama').value = row.nama;
                document.getElementById('editEmail').value = row.email;
                document.getElementById('updateModal').classList.add('show');
            }

            function closeUpdateModal() {
                document.getElementById('updateModal').classList.remove('show');
            }

            // Close modal when clicking outside
            document.getElementById('updateModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeUpdateModal();
                }
            });

            // Close modal with ESC key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeUpdateModal();
                }
            });
        </script>
    </div>
</body>

</html>