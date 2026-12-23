<?php

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);

$conn = connectToDatabase();

/* ================= SEARCH ================= */
$results = [];

$search_type = $_GET["search_type"] ?? "contains";
$username = $username ?? $_SESSION["username"] ?? "Kullanıcı";

if (isset($_GET["q"]) && $_GET["q"] !== "") {
    $keyword = trim($_GET["q"]);
    $escaped_keyword = addcslashes($keyword, "%_");

    switch ($search_type) {
        case "exact":
            $like = $escaped_keyword;
            break;
        case "starts":
            $like = "$escaped_keyword%";
            break;
        case "ends":
            $like = "%$escaped_keyword";
            break;
        default:
            $like = "%$escaped_keyword%";
            break;
    }

    $cols = $conn->query("
        SELECT TABLE_NAME, COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND DATA_TYPE IN ('varchar','text','mediumtext','longtext','char')
    ");

    if ($cols) {
        $allowed_tables = $_SESSION["allowed_tables"] ?? [];

        while ($c = $cols->fetch_assoc()) {
            $table = $c["TABLE_NAME"];
            $column = $c["COLUMN_NAME"];

            if (
                (!isset($allowed_tables[0]) || $allowed_tables[0] !== "ALL") &&
                !in_array($table, $allowed_tables)
            ) {
                continue;
            }

            $sql = "SELECT *, '$table' AS __table, '$column' AS __column
                    FROM `$table`
                    WHERE `$column` LIKE ?
                    LIMIT 10";

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                continue;
            }

            $stmt->bind_param("s", $like);
            $stmt->execute();

            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $results[] = $row;
            }

            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr" class="light">
<head>
<meta charset="UTF-8">
<title>Tablo Arayıcı</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
    @import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Public+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap');

    :root{
      /* Marka / vurgu — tema bağımsız */
      --brass:#c68a3d;
      --brass-hi:#e7ab5f;
      --seal:#a13f34;
      --seal-hi:#c65648;
      --ok:#6f9c76;

      /* Radius */
      --radius:16px;
      --radius-sm:10px;

      /* Tipografi */
      --font-display:'Fraunces', ui-serif, Georgia, serif;
      --font-body:'Public Sans', ui-sans-serif, system-ui, sans-serif;
      --font-mono:'JetBrains Mono', ui-monospace, monospace;
    }

    html.dark{
      --bg:#0f131a;
      --bg-2:#0b0e13;
      --surface:#171d26;
      --surface-2:#1e2530;
      --text:#efe8d6;
      --text-dim:#9c9686;
      --line:rgba(239,232,214,0.12);
      --line-strong:rgba(239,232,214,0.22);
      --shadow:0 18px 40px -18px rgba(0,0,0,0.65);
    }

    html.light{
      --bg:#f3efe4;
      --bg-2:#eae4d3;
      --surface:#fffdf8;
      --surface-2:#f7f2e6;
      --text:#181410;
      --text-dim:#6f6a5b;
      --line:rgba(24,20,16,0.12);
      --line-strong:rgba(24,20,16,0.22);
      --shadow:0 18px 40px -18px rgba(24,20,16,0.25);
    }

    body {
        font-family: var(--font-body);
        background: var(--bg);
        color: var(--text);
        margin: 0;
        padding: 20px;
    }

    .container {
        width: 90%;
        max-width: 1400px;
        margin: 20px auto;
    }

    h2 {
        font-family: var(--font-display);
        font-size: 1.5rem;
        font-weight: 600;
        margin-bottom: 20px;
        color: var(--text);
    }

    .search-form {
        background: var(--surface);
        padding: 20px;
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        border: 1px solid var(--line);
        margin-bottom: 20px;
    }

    .search-input {
        width: 100%;
        max-width: 400px;
        padding: 12px 14px;
        border: 1px solid var(--line-strong);
        border-radius: var(--radius-sm);
        background: var(--surface-2);
        color: var(--text);
        font-family: var(--font-body);
        font-size: 1rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .search-input:focus {
        outline: none;
        border-color: var(--brass);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent);
    }

    .radio-group {
        display: flex;
        gap: 20px;
        margin: 15px 0;
        flex-wrap: wrap;
    }

    .radio-group label {
        display: flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        font-weight: 500;
    }

    .radio-group input[type="radio"] {
        accent-color: var(--brass);
    }

    .btn {
        background: var(--brass);
        color: #1a1206;
        border: none;
        border-radius: 999px;
        padding: 10px 20px;
        font-weight: 700;
        cursor: pointer;
        transition: transform .12s ease, filter .15s ease;
        font-family: var(--font-body);
    }

    .btn:hover { filter: brightness(1.08); }
    .btn:active { transform: scale(.97); }

    .result-count {
        margin-left: 12px;
        color: var(--text-dim);
        font-size: 13px;
        font-family: var(--font-mono);
    }

    table {
        width: 100%;
        border-collapse: collapse;
        background: var(--surface);
        border-radius: var(--radius);
        overflow: hidden;
        box-shadow: var(--shadow);
        border: 1px solid var(--line);
    }

    th, td {
        padding: 12px 16px;
        text-align: left;
        border-bottom: 1px solid var(--line);
    }

    th {
        background: var(--surface-2);
        font-weight: 600;
        color: var(--text-dim);
        font-family: var(--font-mono);
        text-transform: uppercase;
        font-size: 0.75rem;
        letter-spacing: 0.05em;
        position: sticky;
        top: 0;
    }

    tr:hover {
        background: var(--surface-2);
    }

    .no-results {
        text-align: center;
        padding: 40px;
        color: var(--text-dim);
        font-size: 1.1rem;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: var(--brass);
        text-decoration: none;
        font-weight: 600;
        margin-bottom: 20px;
        font-family: var(--font-body);
    }

    .back-link:hover {
        text-decoration: underline;
    }

    .theme-toggle-btn { background: none; border: 1px solid var(--line); color: var(--text-dim); cursor: pointer; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s ease; }
    .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2); }
    .theme-toggle-btn .fa-sun { display: none; }
    .theme-toggle-btn .fa-moon { display: block; }
    html.dark .theme-toggle-btn .fa-sun { display: block; }
    html.dark .theme-toggle-btn .fa-moon { display: none; }
</style>
</head>
<body>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <a href="adminpaneli.php" class="back-link"><i class="fas fa-arrow-left"></i> Panele Dön</a>
        <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir">
            <i class="fas fa-moon"></i><i class="fas fa-sun"></i>
        </button>
    </div>

    <h2>Hoşgeldin <?php echo htmlspecialchars($username); ?></h2>

    <form method="GET" class="search-form">
        <input name="q" class="search-input" placeholder="Arama" value="<?php echo htmlspecialchars($_GET["q"] ?? ""); ?>">

        <div class="radio-group">
            <label>
                <input type="radio" name="search_type" value="contains" <?php echo $search_type === "contains" ? "checked" : ""; ?>>
                İçinde geçiyor
            </label>
            <label>
                <input type="radio" name="search_type" value="exact" <?php echo $search_type === "exact" ? "checked" : ""; ?>>
                Tam eşleşme
            </label>
            <label>
                <input type="radio" name="search_type" value="starts" <?php echo $search_type === "starts" ? "checked" : ""; ?>>
                İle başlıyor
            </label>
            <label>
                <input type="radio" name="search_type" value="ends" <?php echo $search_type === "ends" ? "checked" : ""; ?>>
                İle bitiyor
            </label>
        </div>

        <button type="submit" class="btn"><i class="fas fa-search"></i> Ara</button>

        <?php if (isset($_GET["q"]) && $_GET["q"] !== ""): ?>
            <span class="result-count">
                "<?php echo htmlspecialchars($_GET["q"]); ?>" için <?php echo count($results); ?> sonuç
            </span>
        <?php endif; ?>
    </form>

    <?php if (!empty($results)): ?>

        <table>

            <thead>
                <tr>
                    <th>Tablo</th>
                    <th>Kolon</th>
                    <?php foreach (array_keys($results[0]) as $k): ?>
                        <?php if ($k !== "__table" && $k !== "__column"): ?>
                            <th><?php echo htmlspecialchars($k); ?></th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($results as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row["__table"] ?? ""); ?></td>
                        <td><?php echo htmlspecialchars($row["__column"] ?? ""); ?></td>
                        <?php foreach ($row as $k => $v): ?>
                            <?php if ($k !== "__table" && $k !== "__column"): ?>
                                <td><?php echo htmlspecialchars($v ?? ""); ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>

        </table>

    <?php elseif (isset($_GET["q"])): ?>

        <div class="no-results">
            <i class="fas fa-search" style="font-size: 2rem; margin-bottom: 10px; display: block;"></i>
            Sonuç yok
        </div>

    <?php endif; ?>

</div>

<script>
    (function() {
        const theme = localStorage.getItem('theme');
        if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
        else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
    })();

    document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });
</script>

</body>
</html>