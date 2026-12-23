<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);

if (isset($_GET["logout"])) {
    session_unset();
    session_destroy();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"],
        );
    }
    header("Location: /admin.php");
    exit();
}

$base_dir = __DIR__;
$current_dir_param = isset($_GET["dir"]) ? rtrim(trim($_GET["dir"]), "/") : "";
$current_path = realpath($base_dir . DIRECTORY_SEPARATOR . $current_dir_param);

if ($current_path === false || strpos($current_path, $base_dir) !== 0) {
    $current_dir_param = "";
    $current_path = $base_dir;
}
$current_dir_display = ltrim(
    str_replace(
        DIRECTORY_SEPARATOR,
        "/",
        str_replace($base_dir, "", $current_path),
    ),
    "/",
);

$is_ajax =
    isset($_SERVER["HTTP_X_REQUESTED_WITH"]) &&
    strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) === "xmlhttprequest";

$toast_message = null;
$toast_type = "success";

if (isset($_GET["download"])) {
    $file_to_download_name = basename(trim($_GET["download"]));
    $file_path_download =
        $current_path . DIRECTORY_SEPARATOR . $file_to_download_name;

    if (
        file_exists($file_path_download) &&
        is_file($file_path_download) &&
        strpos(realpath($file_path_download), $base_dir) === 0
    ) {
        header("Content-Description: File Transfer");
        header("Content-Type: application/octet-stream");
        header(
            'Content-Disposition: attachment; filename="' .
                $file_to_download_name .
                '"',
        );
        header("Expires: 0");
        header("Cache-Control: must-revalidate");
        header("Pragma: public");
        header("Content-Length: " . filesize($file_path_download));
        readfile($file_path_download);
        exit();
    }
}

if (isset($_GET["download_backup"]) && $can_edit) {
    $zip_file_name = "site_yedek_" . date("Y-m-d_H-i-s") . ".zip";
    $zip_path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zip_file_name;

    $zip = new ZipArchive();
    if (
        $zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !==
        true
    ) {
        exit("Zip dosyası oluşturulamadı.");
    }

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $base_dir,
            RecursiveDirectoryIterator::SKIP_DOTS,
        ),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($files as $file) {
        $real_path = $file->getRealPath();
        $relative_path = substr($real_path, strlen($base_dir) + 1);

        if ($file->isDir()) {
            $zip->addEmptyDir($relative_path);
        } else {
            $zip->addFile($real_path, $relative_path);
        }
    }
    $zip->close();

    header("Content-Type: application/zip");
    header(
        'Content-Disposition: attachment; filename="' . $zip_file_name . '"',
    );
    header("Content-Length: " . filesize($zip_path));
    readfile($zip_path);
    unlink($zip_path);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_POST["save_file"])) {
    if (isset($_GET["delete"])) {
        if (!$can_delete) {
            $toast_message = "Silme yetkiniz yok.";
            $toast_type = "danger";
        } else {
            $param = $_GET["delete"];
            $path = realpath($base_dir . DIRECTORY_SEPARATOR . $param);
            if ($path && strpos($path, $base_dir) === 0) {
                if (
                    (is_file($path) && @unlink($path)) ||
                    (is_dir($path) && @rmdir($path))
                ) {
                    $toast_message =
                        (is_dir($path) ? "Klasör" : "Dosya") .
                        " başarıyla silindi.";
                } else {
                    $toast_message =
                        "Silme işlemi başarısız. Klasör boş olmayabilir veya izin sorunu var.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Öğe bulunamadı.";
                $toast_type = "danger";
            }
        }
    }

    if ($can_edit) {
        if (isset($_POST["create_folder"])) {
            $name = trim($_POST["folder_name"]);
            if (
                !empty($name) &&
                preg_match('/^[a-zA-Z0-9_.-]+$/', $name) &&
                strpos($name, "..") === false
            ) {
                $path = $current_path . DIRECTORY_SEPARATOR . $name;
                if (!file_exists($path)) {
                    if (@mkdir($path, 0755)) {
                        $toast_message = "Klasör oluşturuldu.";
                    } else {
                        $toast_message = "Klasör oluşturulamadı.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message = "Bu isimde bir öğe zaten var.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Geçersiz klasör adı.";
                $toast_type = "danger";
            }
        }

        if (isset($_POST["create_file"])) {
            $name = trim($_POST["file_name"]);
            if (
                !empty($name) &&
                preg_match('/^[a-zA-Z0-9_.-]+\.[a-zA-Z0-9]+$/', $name) &&
                strpos($name, "..") === false
            ) {
                $path = $current_path . DIRECTORY_SEPARATOR . $name;
                if (!file_exists($path)) {
                    if (@touch($path)) {
                        $toast_message = "Dosya oluşturuldu.";
                    } else {
                        $toast_message =
                            "Dosya oluşturulamadı. İzinleri kontrol edin.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message = "Bu isimde bir dosya zaten var.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message =
                    "Geçersiz dosya adı. Lütfen adı.uzantı formatında girin.";
                $toast_type = "danger";
            }
        }

        if (
            isset($_FILES["upload_file"]) &&
            $_FILES["upload_file"]["error"] == 0
        ) {
            $file = $_FILES["upload_file"];
            if ($file["size"] <= 25 * 1024 * 1024) {
                $path =
                    $current_path .
                    DIRECTORY_SEPARATOR .
                    basename($file["name"]);
                if (!file_exists($path)) {
                    if (move_uploaded_file($file["tmp_name"], $path)) {
                        $toast_message = "Dosya yüklendi.";
                    } else {
                        $toast_message = "Dosya yüklenemedi.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message = "Bu isimde bir dosya zaten var.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Dosya boyutu çok büyük (Maks 25MB).";
                $toast_type = "danger";
            }
        }

        if (isset($_POST["rename_item"])) {
            $old_name = trim($_POST["old_name"]);
            $new_name = trim($_POST["new_name"]);
            if (
                !empty($old_name) &&
                !empty($new_name) &&
                $old_name !== $new_name
            ) {
                $old_path = $current_path . DIRECTORY_SEPARATOR . $old_name;
                $new_path = $current_path . DIRECTORY_SEPARATOR . $new_name;
                if (
                    file_exists($old_path) &&
                    !file_exists($new_path) &&
                    preg_match(
                        '/^[a-zA-Z0-9_.-]+(\.[a-zA-Z0-9]+)?$/',
                        $new_name,
                    )
                ) {
                    if (@rename($old_path, $new_path)) {
                        $toast_message = "Yeniden adlandırıldı.";
                    } else {
                        $toast_message = "Yeniden adlandırılamadı.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message =
                        "Kaynak bulunamadı veya hedef adı geçersiz/mevcut.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Geçersiz dosya adları.";
                $toast_type = "danger";
            }
        }

        if (isset($_POST["copy_item"])) {
            $source_name = trim($_POST["copy_source"]);
            $target_dir_param = trim($_POST["copy_target_dir"]);
            $target_name = trim($_POST["copy_target_name"]);
            if (!empty($source_name) && !empty($target_name)) {
                $source_path = realpath(
                    $base_dir .
                        DIRECTORY_SEPARATOR .
                        $current_dir_display .
                        DIRECTORY_SEPARATOR .
                        $source_name,
                );
                $target_base_path = realpath(
                    $base_dir . DIRECTORY_SEPARATOR . $target_dir_param,
                );

                if (
                    $source_path &&
                    $target_base_path &&
                    strpos($target_base_path, $base_dir) === 0
                ) {
                    $target_path =
                        $target_base_path . DIRECTORY_SEPARATOR . $target_name;
                    if (is_file($source_path) && !file_exists($target_path)) {
                        if (@copy($source_path, $target_path)) {
                            $toast_message = "Dosya kopyalandı.";
                        } else {
                            $toast_message = "Dosya kopyalanamadı.";
                            $toast_type = "danger";
                        }
                    } else {
                        $toast_message =
                            "Kaynak dosya bulunamadı veya hedef zaten mevcut.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message = "Geçersiz kaynak veya hedef dizin.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Geçersiz dosya adları.";
                $toast_type = "danger";
            }
        }

        if (
            isset($_POST["create_zip"]) &&
            isset($_POST["zip_name"]) &&
            isset($_POST["zip_files"]) &&
            class_exists("ZipArchive")
        ) {
            $zip_name = trim($_POST["zip_name"]);
            $zip_files = $_POST["zip_files"];
            if (!empty($zip_name) && !empty($zip_files)) {
                $zip_path =
                    $current_path . DIRECTORY_SEPARATOR . $zip_name . ".zip";
                if (!file_exists($zip_path)) {
                    $zip = new ZipArchive();
                    if ($zip->open($zip_path, ZipArchive::CREATE) === true) {
                        foreach ($zip_files as $file) {
                            $file_path =
                                $current_path . DIRECTORY_SEPARATOR . $file;
                            if (is_file($file_path)) {
                                $zip->addFile($file_path, $file);
                            }
                        }
                        $zip->close();
                        $toast_message = "ZIP arşivi oluşturuldu.";
                    } else {
                        $toast_message = "ZIP arşivi oluşturulamadı.";
                        $toast_type = "danger";
                    }
                } else {
                    $toast_message = "Bu isimde bir dosya zaten var.";
                    $toast_type = "danger";
                }
            } else {
                $toast_message = "Geçersiz ZIP parametreleri.";
                $toast_type = "danger";
            }
        }
    } elseif (!$can_edit) {
        $toast_message = "Düzenleme yetkiniz yok.";
        $toast_type = "danger";
    }
}

function getFileList($dir, $base)
{
    $folders = [];
    $files = [];
    if (is_dir($dir) && ($handle = opendir($dir))) {
        while (false !== ($entry = readdir($handle))) {
            if ($entry != "." && $entry != "..") {
                $full_path = $dir . DIRECTORY_SEPARATOR . $entry;
                $item = [
                    "name" => $entry,
                    "path" => ltrim(
                        str_replace(
                            [$base, DIRECTORY_SEPARATOR],
                            ["", "/"],
                            $full_path,
                        ),
                        "/",
                    ),
                    "is_dir" => is_dir($full_path),
                    "size" => is_dir($full_path) ? 0 : @filesize($full_path),
                    "modified" => @filemtime($full_path),
                    "perms" => substr(
                        sprintf("%o", @fileperms($full_path)),
                        -4,
                    ),
                ];
                if ($item["is_dir"]) {
                    $folders[] = $item;
                } else {
                    $files[] = $item;
                }
            }
        }
        closedir($handle);
    }
    usort($folders, fn($a, $b) => strcasecmp($a["name"], $b["name"]));
    usort($files, fn($a, $b) => strcasecmp($a["name"], $b["name"]));
    return array_merge($folders, $files);
}

function getDirectoryTree($dir, $base_dir)
{
    $tree = [];
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $dir,
            RecursiveDirectoryIterator::SKIP_DOTS,
        ),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            $path = $item->getPathname();
            if (strpos($path, $base_dir) === 0) {
                $relative_path = ltrim(
                    str_replace(
                        [$base_dir, DIRECTORY_SEPARATOR],
                        ["", "/"],
                        $path,
                    ),
                    "/",
                );
                $tree[] = $relative_path;
            }
        }
    }
    sort($tree);
    return $tree;
}

$file_icons = [
    "php" => "fa-brands fa-php",
    "html" => "fa-brands fa-html5",
    "css" => "fa-brands fa-css3-alt",
    "js" => "fa-brands fa-js-square",
    "json" => "fa-solid fa-file-code",
    "md" => "fa-brands fa-markdown",
    "txt" => "fa-solid fa-file-alt",
    "log" => "fa-solid fa-file-alt",
    "jpg" => "fa-solid fa-file-image",
    "jpeg" => "fa-solid fa-file-image",
    "png" => "fa-solid fa-file-image",
    "gif" => "fa-solid fa-file-image",
    "svg" => "fa-solid fa-file-image",
    "webp" => "fa-solid fa-file-image",
    "pdf" => "fa-solid fa-file-pdf",
    "doc" => "fa-solid fa-file-word",
    "docx" => "fa-solid fa-file-word",
    "xls" => "fa-solid fa-file-excel",
    "xlsx" => "fa-solid fa-file-excel",
    "ppt" => "fa-solid fa-file-powerpoint",
    "pptx" => "fa-solid fa-file-powerpoint",
    "zip" => "fa-solid fa-file-archive",
    "rar" => "fa-solid fa-file-archive",
    "7z" => "fa-solid fa-file-archive",
    "tar" => "fa-solid fa-file-archive",
    "gz" => "fa-solid fa-file-archive",
    "exe" => "fa-solid fa-file-executable",
    "sh" => "fa-solid fa-terminal",
    "bat" => "fa-solid fa-terminal",
    "default" => "fa-solid fa-file",
];
function getFileIconClass($filename, $icons)
{
    return $icons[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ??
        $icons["default"];
}
function formatFileSize($bytes)
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . " MB";
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . " KB";
    }
    return $bytes . " B";
}

function render_main_content(
    $base_dir,
    $current_path,
    $can_edit,
    $can_delete,
    $file_icons,
) {
    $search_term = isset($_GET["search"]) ? trim($_GET["search"]) : "";
    $current_dir_param = isset($_GET["dir"])
        ? rtrim(trim($_GET["dir"]), "/")
        : "";
    $current_dir_display = ltrim(
        str_replace(
            DIRECTORY_SEPARATOR,
            "/",
            str_replace($base_dir, "", $current_path),
        ),
        "/",
    );
    $parent_dir_link = empty($current_dir_display)
        ? ""
        : dirname($current_dir_display);
    if ($parent_dir_link === ".") {
        $parent_dir_link = "";
    }

    if (isset($_GET["edit"]) && $can_edit) {
        $file_param = $_GET["edit"];
        $abs_path = realpath($base_dir . DIRECTORY_SEPARATOR . $file_param);
        if (
            $abs_path &&
            strpos($abs_path, $base_dir) === 0 &&
            is_file($abs_path) &&
            is_readable($abs_path)
        ) {

            $edit_file_path = $file_param;
            $file_content_edit = file_get_contents($abs_path);

            $file_dir = dirname($edit_file_path);
            if ($file_dir === ".") {
                $file_dir = "";
            }
            $file_extension = strtolower(
                pathinfo($edit_file_path, PATHINFO_EXTENSION),
            );

            ob_start();
            ?>
            <div class="card"><div class="card-body editor-container">
                <div class="editor-header">
                     <div class="editor-filename"><i class="fas fa-edit"></i> <?php echo htmlspecialchars(
                         $edit_file_path,
                     ); ?></div>
                     <a href="?dir=<?php echo urlencode(
                         $file_dir,
                     ); ?>" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Kapat</a>
                </div>
                <form id="editor-form" method="POST" action="save_handler.php">
                    <input type="hidden" name="file_path_save" value="<?php echo htmlspecialchars(
                        $edit_file_path,
                    ); ?>">
                    <textarea id="code-editor" data-file-ext="<?php echo htmlspecialchars(
                        $file_extension,
                    ); ?>"><?php echo htmlspecialchars(
    $file_content_edit,
); ?></textarea>
                    <input type="hidden" name="file_content_save" id="file_content_save">
                    <br>
                    <button style="margin-left:10px; margin-bottom:10px;" type="submit" name="save_file" class="btn btn-primary"><i class="fas fa-save"></i> Değişiklikleri Kaydet</button>
                </form>
            </div></div>
            <?php return ob_get_clean();
        }
    }

    $file_list_items = getFileList($current_path, $base_dir);
    $search_results = [];
    if (!empty($search_term)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $current_path,
                RecursiveDirectoryIterator::SKIP_DOTS,
            ),
        );
        foreach ($iterator as $file) {
            if (stripos($file->getFilename(), $search_term) !== false) {
                $search_results[] = [
                    "name" => $file->getFilename(),
                    "path" => ltrim(
                        str_replace(
                            [$base_dir, DIRECTORY_SEPARATOR],
                            ["", "/"],
                            $file->getPathname(),
                        ),
                        "/",
                    ),
                    "dir" => ltrim(
                        str_replace(
                            [$base_dir, DIRECTORY_SEPARATOR],
                            ["", "/"],
                            $file->getPath(),
                        ),
                        "/",
                    ),
                    "size" => $file->getSize(),
                    "is_dir" => $file->isDir(),
                    "modified" => $file->getMTime(),
                    "perms" => substr(sprintf("%o", $file->getPerms()), -4),
                ];
            }
        }
    }

    $items_to_display = empty($search_term)
        ? $file_list_items
        : $search_results;
    ob_start();
    ?>
    <div id="file-manager-view">
        <div class="card">
            <div class="card-header"><h2 class="card-title"><i class="fas fa-search"></i> Arama ve Hızlı İşlemler</h2></div>
            <div class="card-body"><div class="actions-grid">
                <form method="GET" action="?" class="action-form">
                    <input type="hidden" name="dir" value="<?php echo htmlspecialchars(
                        $current_dir_display,
                    ); ?>">
                    <input type="text" name="search" placeholder="Geçerli dizinde ara..." class="input-field" value="<?php echo htmlspecialchars(
                        $search_term,
                    ); ?>">
                    <button type="submit" class="btn btn-primary btn-icon" title="Ara"><i class="fas fa-search"></i></button>
                    <?php if (
                        !empty($search_term)
                    ): ?><a href="?dir=<?php echo urlencode(
    $current_dir_display,
); ?>" class="btn btn-danger btn-icon" title="Aramayı Temizle"><i class="fas fa-times"></i></a><?php endif; ?>
                </form>
                <?php if ($can_edit): ?>
                <form method="POST" action="?dir=<?php echo htmlspecialchars(
                    $current_dir_display,
                ); ?>" class="action-form main-action-form">
                    <input type="text" name="folder_name" placeholder="Yeni klasör adı..." class="input-field">
                    <button type="submit" name="create_folder" class="btn btn-primary btn-icon" title="Klasör Oluştur"><i class="fas fa-folder-plus"></i></button>
                </form>
                <form method="POST" action="?dir=<?php echo htmlspecialchars(
                    $current_dir_display,
                ); ?>" class="action-form main-action-form">
                    <input type="text" name="file_name" placeholder="dosya.uzantı" class="input-field">
                    <button type="submit" name="create_file" class="btn btn-primary btn-icon" title="Dosya Oluştur"><i class="fas fa-file"></i></button>
                </form>
                <form method="POST" action="?dir=<?php echo htmlspecialchars(
                    $current_dir_display,
                ); ?>" enctype="multipart/form-data" class="action-form main-action-form">
                    <input type="file" name="upload_file" class="input-field">
                    <button type="submit" class="btn btn-primary btn-icon" title="Dosya Yükle"><i class="fas fa-upload"></i></button>
                </form>
                <?php if (empty($search_term) && class_exists("ZipArchive")): ?>
    				<button type="button" id="open-zip-modal-btn" class="btn btn-primary"><i class="fas fa-archive"></i> Arşivleme İşlemleri</button>
    				<form method="GET" action="" style="display: inline;" id="download-site-form">
        				<input type="hidden" name="download_backup" value="true">
        				<button type="submit" class="btn btn-info"><i class="fas fa-cloud-download-alt"></i> Siteyi İndir</button>
    				</form>
				<?php endif; ?>
                <?php endif; ?>
            </div></div>
        </div>

        <div id="file-list-container" style="position: relative;">
            <div class="loading-overlay"><i class="fas fa-spinner spinner"></i></div>
            <div class="breadcrumb-bar">
                <a href="?dir="><i class="fas fa-home"></i> Ana Dizin</a>
                <?php if (!empty($current_dir_display)) {
                    $parts = explode("/", $current_dir_display);
                    $path = "";
                    foreach ($parts as $part) {
                        $path .= $part;
                        echo '<span class="separator">/</span>';
                        if (rtrim($path, "/") === $current_dir_display) {
                            echo '<span class="current-folder">' .
                                htmlspecialchars($part) .
                                "</span>";
                        } else {
                            echo '<a href="?dir=' .
                                urlencode($path) .
                                '">' .
                                htmlspecialchars($part) .
                                "</a>";
                        }
                        $path .= "/";
                    }
                } ?>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title"><i class="fas fa-list-ul"></i> <?php echo empty(
                    $search_term
                )
                    ? "Dizin İçeriği"
                    : "Arama Sonuçları"; ?></h2></div>
                <div class="card-body" style="padding:0;"><div class="table-wrapper"><table class="file-table">
                    <thead><tr>
                        <th>Ad</th><th>Boyut</th><th>İzinler</th><th>Son Değiştirme</th>
                        <?php if (
                            $can_edit ||
                            $can_delete
                        ): ?><th class="actions-cell">İşlemler</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                        <?php if (
                            empty($search_term) &&
                            !empty($current_dir_display)
                        ): ?>
                        <tr><td><div class="file-name"><i class="fas fa-level-up-alt folder-icon"></i> <a href="?dir=<?php echo urlencode(
                            $parent_dir_link,
                        ); ?>">Üst Dizin</a></div></td><td colspan="<?php echo $can_edit ||
$can_delete
    ? "4"
    : "3"; ?>"></td></tr>
                        <?php endif; ?>
                        <?php if (empty($items_to_display)): ?>
                            <tr><td colspan="<?php echo $can_edit || $can_delete
                                ? "5"
                                : "4"; ?>"><div class="<?php echo empty(
    $search_term
)
    ? "empty-dir"
    : "empty-search"; ?>"><i class="fas fa-box-open"></i><?php echo empty(
    $search_term
)
    ? "Bu klasör boş."
    : "Arama sonucu bulunamadı."; ?></div></td></tr>
                        <?php endif; ?>
                        <?php foreach ($items_to_display as $item): ?>
                        <tr>
                            <td><div class="file-name">
                                <i class="<?php echo $item["is_dir"]
                                    ? "fa-solid fa-folder-open folder-icon"
                                    : getFileIconClass(
                                        $item["name"],
                                        $file_icons,
                                    ); ?>"></i>
                                <?php if (
                                    $item["is_dir"]
                                ): ?><a href="?dir=<?php echo urlencode(
    $item["path"],
); ?>"><?php echo htmlspecialchars($item["name"]); ?></a>
                                <?php else: ?>
                                    <?php if (
                                        $can_edit
                                    ): ?><a href="#" class="item-name-link" data-name="<?php echo htmlspecialchars(
    $item["name"],
); ?>"><?php echo htmlspecialchars($item["name"]); ?></a>
                                    <?php else: ?><a href="<?php echo htmlspecialchars(
    $item["path"],
); ?>" target="_blank"><?php echo htmlspecialchars(
    $item["name"],
); ?></a><?php endif; ?>
                                <?php endif; ?>
                            </div></td>
                            <td class="file-meta"><?php echo $item["is_dir"]
                                ? "-"
                                : formatFileSize($item["size"]); ?></td>
                            <td class="file-meta permission-badge"><?php echo $item[
                                "perms"
                            ] ?? "-"; ?></td>
                            <td class="file-meta"><?php echo date(
                                "d.m.Y H:i",
                                $item["modified"],
                            ); ?></td>
                            <?php if (
                                $can_edit ||
                                $can_delete
                            ): ?><td class="actions-cell">
                                <?php if (!$item["is_dir"] && $can_edit): ?>
                                    <a href="?dir=<?php echo urlencode(
                                        $item["dir"] ?? $current_dir_display,
                                    ); ?>&edit=<?php echo urlencode(
    $item["path"],
); ?>" class="btn btn-primary btn-sm" title="Düzenle"><i class="fas fa-edit"></i></a>
                                    <a href="?dir=<?php echo urlencode(
                                        $item["dir"] ?? $current_dir_display,
                                    ); ?>&download=<?php echo urlencode(
    $item["name"],
); ?>" class="btn btn-info btn-sm" title="İndir"><i class="fas fa-download"></i></a>
                                <?php endif; ?>
                                <?php if ($can_delete): ?>
                                <a href="?dir=<?php echo urlencode(
                                    $item["dir"] ?? $current_dir_display,
                                ); ?>&delete=<?php echo urlencode(
    $item["path"],
); ?>" class="btn btn-danger btn-sm delete-btn" title="Sil"><i class="fas fa-trash"></i></a>
                                <?php endif; ?>
                            </td><?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div></div>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}

if ($is_ajax) {
    header("Content-Type: application/json");
    if (isset($_GET["get_dir_tree"])) {
        $dir_tree = getDirectoryTree($base_dir, $base_dir);
        echo json_encode(["dirs" => $dir_tree]);
        exit();
    }
    $html = render_main_content(
        $base_dir,
        $current_path,
        $can_edit,
        $can_delete,
        $file_icons,
    );
    echo json_encode(["html" => $html]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dosya Yöneticisi - Yönetim Paneli</title>
   
    <link rel="icon" href="data:image/svg+xml,<svg xmlns%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🗂️</text></svg>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Exo+2:wght@800&family=Fira+Code:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/codemirror.min.css">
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

        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        html{scroll-behavior:smooth}
        body{font-family:var(--font-body);background-color:var(--bg);color:var(--text);line-height:1.5;-webkit-font-smoothing:antialiased;transition:background-color .3s,color .3s}
        .app-container{display:flex;min-height:100vh}
        .sidebar{width:260px;background-color:var(--surface);border-right:1px solid var(--line);display:flex;flex-direction:column;flex-shrink:0;transition:transform .3s ease,background-color .3s;position:relative}
        .sidebar-header{padding:1.5rem;border-bottom:1px solid var(--line);text-align:center}
        .sidebar .logo{font-family:var(--font-display);font-size:2rem;font-weight:600;color:var(--brass);text-decoration:none}
        .sidebar-nav{flex-grow:1;overflow-y:auto;padding:1rem}
        .nav-section-title{padding:.5rem .75rem;margin-top:1rem;font-size:.75rem;font-weight:600;color:var(--text-dim);text-transform:uppercase;letter-spacing:.05em;font-family:var(--font-mono)}
        .sidebar-menu{list-style:none}
        .sidebar-menu li a{display:flex;align-items:center;gap:.8rem;padding:.7rem .9rem;border-radius:999px;color:var(--text-dim);text-decoration:none;font-weight:500;margin:.25rem 0;transition:all .2s ease;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .sidebar-menu li a:hover{background-color:var(--surface-2);color:var(--brass)}
        .sidebar-menu li a.active{background-color:var(--brass);color:#1a1206;font-weight:600}
        .sidebar-menu li a i{width:20px;text-align:center;font-size:1.1rem}
        .main-wrapper{display:flex;flex-direction:column;flex-grow:1;width:calc(100% - 260px);min-width:0}
        .main-header{background-color:var(--surface);border-bottom:1px solid var(--line);padding:.8rem 1.5rem;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:50;height:65px;flex-shrink:0;transition:background-color .3s}
        .header-left{display:flex;align-items:center;gap:1rem}
        .menu-toggle{display:none;background:0 0;border:none;font-size:1.5rem;cursor:pointer;color:var(--text)}
        .header-title{font-family:var(--font-display);font-size:1.5rem;font-weight:600;color:var(--text)}
        .header-right{display:flex;align-items:center;gap:1rem}
        .theme-toggle-btn{background:0 0;border:1px solid var(--line);color:var(--text-dim);cursor:pointer;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.1rem;transition:all .2s ease}
        .theme-toggle-btn:hover{color:var(--brass);border-color:var(--brass);background-color:var(--surface-2)}
        .theme-toggle-btn .fa-sun{display:none}
        .theme-toggle-btn .fa-moon{display:block}
        html.dark .theme-toggle-btn .fa-sun{display:block}
        html.dark .theme-toggle-btn .fa-moon{display:none}
        .user-profile-badge{display:inline-flex;align-items:center;background-color:var(--surface-2);padding:.3rem .4rem .3rem 1rem;border-radius:50px;border:1px solid var(--line)}
        .logout-btn{background:0 0;border:none;color:var(--text-dim);cursor:pointer;font-size:.9rem;font-weight:500;display:flex;align-items:center;gap:.5rem;padding:.5rem;border-radius:999px;transition:all .2s ease}
        .logout-btn:hover{color:var(--seal);background-color:var(--surface-2)}
        .main-content{padding:2rem;overflow-y:auto;flex-grow:1;min-width:0}
        .card{background-color:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--line);margin-bottom:2rem;overflow:hidden;transition:background-color .3s}
        .card-header{padding:1rem 1.5rem;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center}
        .card-title{font-family:var(--font-display);font-size:1.25rem;font-weight:600;display:flex;align-items:center;gap:.75rem}
        .card-title i{color:var(--brass)}
        .card-body{padding:1.5rem}
        .input-field{width:100%;padding:.75rem 1rem;font-size:1rem;background-color:var(--surface-2);border:1px solid var(--line-strong);border-radius:var(--radius-sm);color:var(--text);transition:border-color .2s ease,box-shadow .2s ease,background-color .3s;font-family:var(--font-body)}
        .input-field:focus{outline:0;border-color:var(--brass);box-shadow:0 0 0 2px color-mix(in srgb,var(--brass) 45%,transparent)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;padding:.6rem 1.2rem;font-size:.9rem;font-weight:700;border-radius:999px;cursor:pointer;text-decoration:none;transition:transform .12s ease,filter .15s ease;white-space:nowrap;-webkit-user-select:none;user-select:none;border:1px solid transparent;font-family:var(--font-body)}
        .btn:hover{filter:brightness(1.08)}
        .btn:active{transform:scale(.97)}
        .btn-primary{background-color:var(--brass);color:#1a1206;border-color:var(--brass)}
        .btn-danger{background-color:var(--seal);color:#fff;border-color:var(--seal)}
        .btn-info{background-color:var(--ok);color:#fff;border-color:var(--ok)}
        .btn-secondary{background-color:var(--text-dim);color:#fff;border-color:var(--text-dim)}
        .btn-sm{padding:.4rem .8rem;font-size:.8rem}
        .btn-icon{padding:.6rem}
        .table-wrapper{overflow-x:auto;border:1px solid var(--line);border-radius:var(--radius)}
        .file-table{border-collapse:collapse;width:100%}
        .file-table th,.file-table td{padding:1rem 1.25rem;text-align:left;vertical-align:middle;white-space:nowrap}
        .file-table th{background-color:var(--surface-2);font-weight:600;color:var(--text-dim);text-transform:uppercase;font-size:.75rem;letter-spacing:.05em;border-bottom:2px solid var(--line);font-family:var(--font-mono)}
        .file-table tbody tr:hover{background-color:var(--surface-2)}
        .file-table td{border-bottom:1px solid var(--line)}
        .file-name{display:flex;align-items:center;gap:.5rem}
        .folder-icon{color:var(--brass)}
        .file-meta{color:var(--text-dim);font-size:.9rem}
        .permission-badge{font-family:var(--font-mono);font-size:.8rem;background-color:var(--surface-2);padding:.25rem .5rem;border-radius:4px}
        .actions-cell{text-align:right}
        .breadcrumb-bar{display:flex;align-items:center;gap:.5rem;padding:1rem 1.5rem;background-color:var(--surface-2);border-bottom:1px solid var(--line);font-size:.9rem}
        .breadcrumb-bar a{color:var(--brass);text-decoration:none}
        .breadcrumb-bar a:hover{text-decoration:underline}
        .separator{color:var(--text-dim)}
        .current-folder{font-weight:600;color:var(--text)}
        .actions-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:1rem}
        .action-form{display:flex;gap:.5rem}
        .action-form .input-field{flex-grow:1}
        .empty-dir,.empty-search{text-align:center;padding:3rem;color:var(--text-dim)}
        .empty-dir i,.empty-search i{font-size:3rem;margin-bottom:1rem;display:block;color:var(--line)}
        .toast-container{position:fixed;top:20px;right:20px;z-index:999;display:flex;flex-direction:column;gap:1rem;max-width:400px;pointer-events:none;margin:0!important;padding:0!important}
        .toast{display:flex;align-items:center;gap:1rem;padding:1rem 1.5rem;border-radius:var(--radius);box-shadow:var(--shadow);color:#fff;font-weight:500;min-width:320px;max-width:400px;word-wrap:break-word;pointer-events:auto;backdrop-filter:blur(8px);border:1px solid var(--line);transform:translateX(120%);opacity:0;animation:slideInFromRight .4s cubic-bezier(.68,-.55,.265,1.55) forwards,slideOutToRight .3s ease-in 4.5s forwards}
        @keyframes slideInFromRight{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
        @keyframes slideOutToRight{from{transform:translateX(0);opacity:1}to{transform:translateX(120%);opacity:0}}
        .toast-success{background:var(--ok);color:white}
        .toast-danger{background:var(--seal);color:white}
        .sidebar-overlay{display:none}
        .sidebar-close-btn{display:none}
        .modal-overlay{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;z-index:1000;opacity:0;visibility:hidden;transition:opacity .3s ease,visibility .3s}
        .modal-overlay.open{opacity:1;visibility:visible}
        .modal-container{background-color:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--line);max-width:500px;width:90%;max-height:90vh;overflow-y:auto}
        .modal-header{padding:1rem 1.5rem;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center}
        .modal-title{font-family:var(--font-display);font-size:1.25rem;font-weight:600;color:var(--text)}
        .modal-close-btn{background:0 0;border:none;color:var(--text-dim);cursor:pointer;font-size:1.25rem;padding:.5rem;border-radius:999px;transition:all .2s ease}
        .modal-close-btn:hover{color:var(--seal);background-color:var(--surface-2)}
        .modal-body{padding:1.5rem}
        .modal-footer{padding:1rem 1.5rem;border-top:1px solid var(--line);display:flex;gap:.5rem;justify-content:flex-end}
        .form-group{margin-bottom:1rem}
        .form-group label{display:block;font-weight:600;margin-bottom:.5rem;color:var(--text)}
        .editor-container{padding:0}
        .editor-header{display:flex;justify-content:space-between;align-items:center;padding:1rem 1.5rem;border-bottom:1px solid var(--line);background-color:var(--surface-2)}
        .editor-filename{font-family:var(--font-mono);font-size:.9rem;color:var(--text)}
        #code-editor{width:100%;height:400px;font-family:var(--font-mono);font-size:14px;line-height:1.5;border:1px solid var(--line);border-radius:var(--radius-sm);background-color:var(--surface-2);color:var(--text);padding:1rem}
        .loading-overlay{position:absolute;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.3);display:flex;align-items:center;justify-content:center;z-index:10;opacity:0;pointer-events:none;transition:opacity .2s}
        .loading-overlay.active{opacity:1;pointer-events:auto}
        .spinner{animation:spin 1s linear infinite;color:var(--brass);font-size:2rem}
        @keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
        @media (max-width:1024px){.sidebar{position:fixed;top:0;left:0;bottom:0;transform:translateX(-100%);z-index:1000}.sidebar.open{transform:translateX(0)}.sidebar-overlay{display:block;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.5);z-index:999;opacity:0;visibility:hidden;transition:opacity .3s ease,visibility .3s}.sidebar-overlay.open{opacity:1;visibility:visible}.menu-toggle{display:block}.main-wrapper{width:100%}.sidebar-close-btn{display:block;position:absolute;top:1.25rem;right:1.25rem;background:0 0;border:none;color:var(--text-dim);font-size:1.5rem;cursor:pointer;transition:color .2s}}
        @media (max-width:768px){.main-content{padding:1rem}.header-title{display:none}.header-right{gap:.5rem}.toast-container{top:10px;right:10px;left:10px;max-width:none}.toast{min-width:auto;max-width:none;margin:0}.actions-grid{grid-template-columns:1fr}.breadcrumb-bar{overflow-x:auto;white-space:nowrap}.file-table{font-size:.85rem}.file-table th,.file-table td{padding:.75rem 1rem}}
        ::-webkit-scrollbar{width:10px;height:10px}::-webkit-scrollbar-track{background:0 0}::-webkit-scrollbar-thumb{background-color:rgba(120,120,120,.4);border-radius:10px;border:2px solid transparent;background-clip:content-box;transition:background-color .2s ease-out}::-webkit-scrollbar-thumb:hover{background-color:rgba(100,100,100,.7)}html.dark ::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,.2)}html.dark ::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,.4)}*{scrollbar-width:thin;scrollbar-color:rgba(120,120,120,.7) transparent}html.dark *{scrollbar-color:rgba(255,255,255,.4) transparent}
    </style>
    <script>
        (function(){const e=localStorage.getItem("theme");e==="dark"?document.documentElement.classList.add("dark"):document.documentElement.classList.remove("dark")})();
    </script>
</head>
<body>

<div id="app-container" class="app-container">
    <div class="sidebar-overlay" id="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <button class="sidebar-close-btn" id="sidebar-close-btn"><i class="fas fa-times"></i></button>
        <div class="sidebar-header"><a href="dosya.php" class="logo">NiceShare</a></div>
        <div class="sidebar-nav">
            <div class="nav-section-title">Menü</div>
            <ul class="sidebar-menu">
                <?php if (
                    $is_god
                ): ?><li style="background-color:var(--brass); border-radius:999px;"><a style="color:#1a1206;" href="yetkili_yonetim.php"><i class="fas fa-crown"></i> Yetkili Yönetimi</a></li><?php endif; ?>
                <?php if (
                    can_access_page("kullanicilariyonet.php")
                ): ?><li><a href="kullanicilariyonet.php"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li><?php endif; ?>
                <?php if (
                    can_access_page("mesajlari_yonet.php")
                ): ?><li><a href="mesajlari_yonet.php"><i class="fas fa-envelope"></i> Gelen Kutusu</a></li><?php endif; ?>
                <?php if (
                    can_access_page("toplusil.php")
                ): ?><li><a href="toplusil.php"><i class="fas fa-trash"></i> Toplu Silici</a></li><?php endif; ?>
                <?php if (
                    can_access_page("cmd.php")
                ): ?><li><a href="cmd.php"><i class="fas fa-terminal"></i> CMD</a></li><?php endif; ?>
                <?php if (
                    can_access_page("dosya.php")
                ): ?><li><a href="dosya.php" class="active"><i class="fas fa-folder-open"></i> Dosyalar</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sql_sorgu.php")
                ): ?><li><a href="sql_sorgu.php"><i class="fas fa-terminal"></i> SQL Sorgusu</a></li><?php endif; ?>
               
                <?php if (
                    can_access_page("slmmm.php")
                ): ?><li><a href="slmmm.php"><i class="fas fa-user-slash"></i> Ban Sayfası</a></li><?php endif; ?>
                <?php if (
                    can_access_page("ai_yonetim.php")
                ): ?><li><a href="ai_yonetim.php"><i class="fas fa-microchip"></i> AI Yönetim</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sohbetadmin.php")
                ): ?><li><a href="sohbetadmin.php"><i class="fas fa-user-shield"></i> Sohbet Kontrol</a></li><?php endif; ?>
            </ul>
            <div class="nav-section-title">Veritabanı Paneli</div>
            <ul class="sidebar-menu"><li><a href="adminpaneli.php"><i class="fas fa-tachometer-alt"></i> Veri Paneli</a></li></ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="main-header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle"><i class="fas fa-bars"></i></button>
                <h1 class="header-title">Dosya Yöneticisi</h1>
            </div>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                <div class="user-profile-badge desktop-only">
                    <div style="display: flex; flex-direction: column; line-height: 1.2; margin-right: 0.8rem; text-align: right;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text);"><?php echo htmlspecialchars(
                            strtoupper($username),
                        ); ?></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--brass);"><?php echo $is_god
                            ? "GELİŞTİRİCİ"
                            : "YETKİLİ"; ?></span>
                    </div>
                    <div style="width: 34px; height: 34px; border-radius: 50%; background: var(--brass); color: #1a1206; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; box-shadow: 0 2px 5px rgba(0,0,0,0.2);">
                        <?php echo strtoupper(
                            mb_substr($username, 0, 1, "UTF-8"),
                        ); ?>
                    </div>
                </div>
                <a href="?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i> Çıkış</a>
            </div>
        </header>

        <main class="main-content">
            <?php echo render_main_content(
                $base_dir,
                $current_path,
                $can_edit,
                $can_delete,
                $file_icons,
            ); ?>
        </main>
    </div>
</div>

<?php if ($can_edit): ?>
<div class="modal-overlay" id="item-modal">
    <div class="modal-container">
        <div class="modal-header">
            <h3 class="modal-title" id="modal-title">Öğeyi Yönet</h3>
            <button class="modal-close-btn" data-modal-id="item-modal"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="?dir=<?php echo htmlspecialchars(
            $current_dir_display,
        ); ?>" id="item-modal-form">
            <div class="modal-body">
                <input type="hidden" name="old_name" id="old_name_input">
                 <div class="form-group">
                    <label for="new_name_input">Yeni Ad</label>
                    <input type="text" name="new_name" id="new_name_input" class="input-field" required>
                </div>
                 <div class="form-group" id="copy-actions">
                    <label for="copy_target_name_input">Kopya Adı</label>
                    <input type="text" name="copy_target_name" id="copy_target_name_input" class="input-field">
                    <label for="copy_target_dir_select" style="margin-top:1rem;">Hedef Dizin</label>
                    <select name="copy_target_dir" id="copy_target_dir_select" class="input-field"></select>
                </div>
            </div>
            <div class="modal-footer">
                <input type="hidden" name="copy_source" id="copy_source_input">
                <button type="submit" name="rename_item" class="btn btn-primary" id="rename_item_btn">Yeniden Adlandır</button>
                <button type="submit" name="copy_item" id="copy_item_btn" class="btn btn-primary">Kopyala</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="zip-modal">
    <div class="modal-container">
        <div class="modal-header">
            <h3 class="modal-title">Arşiv Oluştur</h3>
            <button class="modal-close-btn" data-modal-id="zip-modal"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="?dir=<?php echo htmlspecialchars(
            $current_dir_display,
        ); ?>" id="zip-modal-form">
            <div class="modal-body">
                <div class="form-group">
                    <label>Arşivlenecek Dosyaları Seçin</label>
                    <select multiple name="zip_files[]" class="input-field" style="height: 150px; padding: 0.5rem;">
                        <?php foreach (
                            getFileList($current_path, $base_dir)
                            as $item
                        ):
                            if (!$item["is_dir"]): ?>
                            <option value="<?php echo htmlspecialchars(
                                $item["name"],
                            ); ?>"><?php echo htmlspecialchars(
    $item["name"],
); ?></option>
                        <?php endif;
                        endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="zip_name_input">Arşiv Adı (Uzantısız)</label>
                    <input type="text" name="zip_name" id="zip_name_input" class="input-field" placeholder="ornegin 'yedeklerim'" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="create_zip" class="btn btn-primary"><i class="fas fa-file-archive"></i> Arşivi Oluştur</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="toast-container" id="toast-container"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/codemirror.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/xml/xml.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/javascript/javascript.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/css/css.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/php/php.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/clike/clike.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/edit/matchbrackets.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/search/searchcursor.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/search/search.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/dialog/dialog.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/search/jump-to-line.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/search/matchesonscrollbar.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/edit/closebrackets.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/edit/closetag.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/hint/show-hint.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/hint/xml-hint.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/hint/html-hint.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/hint/css-hint.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/addon/hint/javascript-hint.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.15/mode/htmlmixed/htmlmixed.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    <?php if ($toast_message): ?>showToast('<?php echo addslashes(
    $toast_message,
); ?>', '<?php echo $toast_type; ?>');<?php endif; ?>

    const mainContent = document.querySelector('.main-content');
    let codeMirrorInstance = null;

    const saveFile = () => {
        const form = document.getElementById('editor-form');
        if (!form || !codeMirrorInstance) return;

        form.querySelector('#file_content_save').value = codeMirrorInstance.getValue();
        const formData = new FormData(form);

        fetch(form.action, { method: 'POST', body: formData })
        .then(res => {
            if (!res.ok) throw new Error(`HTTP hatası! Durum: ${res.status}`);
            return res.json();
        })
        .then(data => {
            showToast(data.message, data.status);
        })
        .catch(error => {
            console.error('Kaydetme hatası:', error);
            showToast('Kaydetme başarısız.', 'danger');
        });
    };

    const navigate = async (url, pushState = true) => {
        const loadingOverlay = mainContent.querySelector('.loading-overlay');
        if (loadingOverlay) loadingOverlay.classList.add('visible');

        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Network hatası');
            const data = await response.json();

            if (pushState) {
                const newUrl = new URL(window.location);
                const params = new URLSearchParams(url.split('?')[1] || '');
                newUrl.search = params.toString();
                history.pushState({ path: newUrl.search }, '', newUrl);
            }
            mainContent.innerHTML = data.html;
            initCodeMirror();
        } catch (error) {
            showToast('İçerik yüklenemedi.', 'danger');
        }
    };

    const initCodeMirror = () => {
        const editorTextarea = document.getElementById('code-editor');
        if (editorTextarea) {
            const fileExt = editorTextarea.dataset.fileExt || 'php';
            let mode = 'application/x-httpd-php';
            switch (fileExt) {
                case 'js': case 'json': mode = 'javascript'; break;
                case 'html': mode = 'htmlmixed'; break;
                case 'css': mode = 'css'; break;
                case 'xml': mode = 'xml'; break;
            }

            codeMirrorInstance = CodeMirror.fromTextArea(editorTextarea, {
                lineNumbers: true, mode: mode, theme: "dracula", matchBrackets: true, indentUnit: 4,
                indentWithTabs: true, lineWrapping: false, autoCloseBrackets: true, autoCloseTags: true,
                extraKeys: {
                    "Ctrl-S": saveFile, "Cmd-S": saveFile, "Ctrl-F": "find", "Cmd-F": "find",
                    "Shift-Ctrl-F": "replace", "Shift-Cmd-F": "replace", "Shift-Ctrl-R": "replaceAll",
                    "Shift-Cmd-R": "replaceAll", "Ctrl-Space": "autocomplete"
                }
            });
        }
    };

    document.body.addEventListener('click', (e) => {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        const menuToggle = e.target.closest('#menu-toggle');
        const closeBtn = e.target.closest('#sidebar-close-btn');
        if (menuToggle) { sidebar.classList.add('open'); overlay.classList.add('open'); }
        if (closeBtn || e.target === overlay) { sidebar.classList.remove('open'); overlay.classList.remove('open'); }

        const themeToggle = e.target.closest('#theme-toggle');
        if (themeToggle) {
            const doc = document.documentElement;
            doc.classList.contains("dark") ? (doc.classList.remove("dark"), localStorage.setItem("theme","light")) : (doc.classList.add("dark"), localStorage.setItem("theme","dark"));
        }

        const link = e.target.closest('a');
        if (link && !link.target && (link.href.includes('?dir=') || link.href.includes('?edit='))) {
            if (!link.href.includes('&download=')) {
                e.preventDefault();
                navigate(link.href);
            }
        }

        <?php if ($can_edit || $can_delete): ?>
        const deleteBtn = e.target.closest('.delete-btn');
        if (deleteBtn) {
            e.preventDefault();
            if (confirm('Bu öğeyi silmek istediğinizden emin misiniz?')) {
                const currentUrl = window.location.href;
                fetch(deleteBtn.href, { method: 'POST' }).then(() => navigate(currentUrl, false));
            }
        }

        const openModal = (modalId) => {
            const modal = document.getElementById(modalId);
            if (modal) modal.classList.add('open');
        }

        const closeModal = (modalId) => {
            const modal = document.getElementById(modalId);
            if (modal) modal.classList.remove('open');
        }

        if (e.target.closest('#open-zip-modal-btn')) openModal('zip-modal');

        const modalCloseBtn = e.target.closest('.modal-close-btn');
        if (modalCloseBtn) {
             const modalId = modalCloseBtn.getAttribute('data-modal-id');
             if(modalId) closeModal(modalId);
        }

        const modalOverlay = e.target.closest('.modal-overlay');
        if (modalOverlay && e.target === modalOverlay) modalOverlay.classList.remove('open');

        const itemNameLink = e.target.closest('.item-name-link');
        if (itemNameLink) {
            e.preventDefault();
            const itemName = itemNameLink.dataset.name;
            const modal = document.getElementById('item-modal');
            modal.querySelector('#modal-title').textContent = `"${itemName}" Yönet`;
            modal.querySelector('#old_name_input').value = itemName;
            modal.querySelector('#new_name_input').value = itemName;
            modal.querySelector('#copy_target_name_input').value = `kopya-${itemName}`;
            modal.querySelector('#copy_source_input').value = itemName;

            fetch('?get_dir_tree=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => res.json())
                .then(data => {
                    const select = document.getElementById('copy_target_dir_select');
                    select.innerHTML = '<option value="">Ana Dizin</option>';
                    const currentDir = new URLSearchParams(window.location.search).get('dir') || '';
                    data.dirs.forEach(dir => {
                        const option = document.createElement('option');
                        option.value = dir; option.textContent = dir;
                        if (dir === currentDir) option.selected = true;
                        select.appendChild(option);
                    });
                });

            openModal('item-modal');
        }
        <?php endif; ?>
    });

    document.body.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form) return;

        if (form.id === 'editor-form') { e.preventDefault(); saveFile(); }
        else if (form.classList.contains('main-action-form') || form.id === 'item-modal-form' || form.id === 'zip-modal-form') {
            e.preventDefault();
            const formData = new FormData(form);
            if (e.submitter && e.submitter.name) formData.append(e.submitter.name, e.submitter.value);
            const currentUrl = window.location.href;
            fetch(form.action, { method: 'POST', body: formData })
                .then(() => {
                    navigate(currentUrl, false);
                    if(form.closest('.modal-overlay')) form.closest('.modal-overlay').classList.remove('open');
                });
        }
    });

    window.addEventListener('popstate', (event) => {
        const path = event.state ? event.state.path : '';
        navigate(window.location.pathname + path, false);
    });

    initCodeMirror();
});

function showToast(e,t="success"){const n=document.getElementById("toast-container"),o=document.createElement("div");o.className=`toast toast-${t}`;const c=t==="success"?"fa-check-circle":"fa-times-circle";o.innerHTML=`<i class="fas ${c}"></i><span>${e}</span>`;n.appendChild(o);setTimeout(()=>{o.remove()},5e3)}
</script>
</body>
</html>
