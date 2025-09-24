<?php
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

require_once "Parsedown.php"; 
$Parsedown = new Parsedown();

$repos = [
    "android-sdk" => ["owner" => "mappls-api", "name" => "mappls-android-sdk", "branch" => "main", "title" => "Android SDK", "description" => "Android SDK for native mobile app development with mapping features"],
    "ios-sdk" => ["owner" => "mappls-api", "name" => "mappls-ios-sdk", "branch" => "main", "title" => "iOS SDK", "description" => "iOS SDK for native iPhone and iPad applications"],
    "web-sdk" => ["owner" => "mappls-api", "name" => "mappls-web-map-js", "branch" => "main", "title" => "Web SDK", "description" => "JavaScript SDK for web-based interactive maps"],
    "web-plugins" => ["owner" => "mappls-api", "name" => "mappls-web-plugins", "branch" => "main", "title" => "Web Plugins", "description" => "Additional plugins and widgets for web integration"],
    "rest-apis" => ["owner" => "mappls-api", "name" => "mappls-rest-apis", "branch" => "main", "title" => "REST APIs", "description" => "REST API documentation for server-side integration"],
    "app-widgets" => ["owner" => "mappls-api", "name" => "mappls-app-widgets", "branch" => "main", "title" => "App Widgets", "description" => "Ready-to-use widgets for various applications"],
];

// Get the base URL for the application
$scriptPath = dirname($_SERVER['SCRIPT_NAME']);
$baseUrl = $scriptPath;
if ($baseUrl === '/') {
    $baseUrl = '';
}

// For now, use query parameters for routing
$selectedRepoKey = isset($_GET['tab']) ? $_GET['tab'] : null;
$file = isset($_GET['file']) ? $_GET['file'] : "README.md";

// Validate repo key
if ($selectedRepoKey && !isset($repos[$selectedRepoKey])) {
    $selectedRepoKey = null;
}

// Ensure file has .md extension
if ($selectedRepoKey && substr($file, -3) !== '.md') {
    $file .= '.md';
}

$isAjax = isset($_GET['ajax']);

        // Handle AJAX requests
        if ($isAjax && $selectedRepoKey) {
            header('Content-Type: application/json');
            
            if (isset($_GET['action'])) {
                switch ($_GET['action']) {
                    case 'getFiles':
                        $files = fetchRepoFileTree($repos[$selectedRepoKey]["owner"], $repos[$selectedRepoKey]["name"], $repos[$selectedRepoKey]["branch"]);
                        echo json_encode($files);
                        exit;
                        
                    case 'getContent':
                        $repo = $repos[$selectedRepoKey];
                        $fullFilePath = findFileInRepo($repos[$selectedRepoKey]["owner"], $repos[$selectedRepoKey]["name"], $repos[$selectedRepoKey]["branch"], $file);
                        
                        if (!$fullFilePath) {
                            echo json_encode(['error' => 'File not found: ' . $file]);
                            exit;
                        }
                        
                        $content = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $fullFilePath);
                        
                        // Fix internal markdown links to use query parameters
                        $content = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($baseUrl, $selectedRepoKey) {
                            $filename = basename($m[1]);
                            // Remove .md extension for URL display
                            $cleanFilename = preg_replace('/\.md$/i', '', $filename);
                            return "](" . $baseUrl . "/?tab=" . $selectedRepoKey . "&file=" . urlencode($cleanFilename) . ")";
                        }, $content);
                        
                        $content = preg_replace_callback('/^(#{1,6})\s+(.+)$/m', function($matches) {
                            $level = strlen($matches[1]);
                            $text = trim($matches[2]);
                            $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($text, '-')));
                            return $matches[1] . ' <span id="' . $id . '">' . $text . '</span>';
                        }, $content);
                        
                        $htmlContent = $Parsedown->text($content);
                        $headings = extractHeadings($content);
                        
                        echo json_encode([
                            'content' => $htmlContent,
                            'headings' => $headings,
                            'file' => $file,
                            'repo' => $repo
                        ]);
                        exit;
                }
            }
            exit;
        }

function fetchRepoFileTree($owner, $repo, $branch) {
    $url = "https://api.github.com/repos/$owner/$repo/git/trees/$branch?recursive=1";
    $ctx = stream_context_create(["http" => ["user_agent" => "PHPDocsViewer"]]);
    $json = @file_get_contents($url, false, $ctx);
    if (!$json) return [];
    $data = json_decode($json, true);
    if (!isset($data["tree"])) return [];
    
    $files = [];
    foreach ($data["tree"] as $item) {
        if ($item["type"] == "blob" 
            && preg_match('/\.md$/i', $item["path"]) 
            && stripos($item["path"], "changelog") === false
        ) {
            $files[] = [
                'path' => $item["path"],
                'filename' => basename($item["path"])
            ];
        }
    }
    return $files;
}

function findFileInRepo($owner, $repo, $branch, $filename) {
    $files = fetchRepoFileTree($owner, $repo, $branch);
    
    // First try exact match
    foreach ($files as $file) {
        if ($file['filename'] === $filename) {
            return $file['path'];
        }
    }
    
    // If not found and doesn't end with .md, try adding .md
    if (substr($filename, -3) !== '.md') {
        $filename .= '.md';
        foreach ($files as $file) {
            if ($file['filename'] === $filename) {
                return $file['path'];
            }
        }
    }
    
    return null;
}

function fetchMarkdownFromGitHub($owner, $repo, $branch, $filePath) {
    $url = "https://raw.githubusercontent.com/$owner/$repo/$branch/$filePath";
    $ctx = stream_context_create(["http" => ["user_agent" => "PHPDocsViewer"]]);
    $content = @file_get_contents($url, false, $ctx);
    
    if (!$content) {
        return "# Error\nCould not load **$filePath** from $repo.";
    }
    
    $headerPattern = '/^##\s*\*\*Important Note\*\*.*?(?=^#[^#]|\Z)/ms';
    $content = preg_replace($headerPattern, '', $content);
    
    $footerPattern = '/For any queries and support, please contact:.*$/s';
    $content = preg_replace($footerPattern, '', $content);
    
    $content = preg_replace('/\n\s*\n\s*\n/', "\n\n", $content);
    $content = trim($content);
    
    return $content;
}

function extractHeadings($markdown) {
    $headings = [];
    $lines = explode("\n", $markdown);
    
    foreach ($lines as $line) {
        if (preg_match('/^(#{1,6})\s+(.+)$/', trim($line), $matches)) {
            $level = strlen($matches[1]);
            $text = trim($matches[2]);
            $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($text, '-')));
            $headings[] = [
                'level' => $level,
                'text' => $text,
                'id' => $id
            ];
        }
    }
    
    return $headings;
}

// Get current page data for initial load
$currentFiles = [];
$currentContent = '';
$currentHeadings = [];

if ($selectedRepoKey) {
    $currentFiles = fetchRepoFileTree($repos[$selectedRepoKey]["owner"], $repos[$selectedRepoKey]["name"], $repos[$selectedRepoKey]["branch"]);
    $repo = $repos[$selectedRepoKey];
    $fullFilePath = findFileInRepo($repos[$selectedRepoKey]["owner"], $repos[$selectedRepoKey]["name"], $repos[$selectedRepoKey]["branch"], $file);
    
    if ($fullFilePath) {
        $currentContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $fullFilePath);
        
        // Process content for query parameter URLs
        $currentContent = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($baseUrl, $selectedRepoKey) {
            $filename = basename($m[1]);
            $cleanFilename = preg_replace('/\.md$/i', '', $filename);
            return "](" . $baseUrl . "/?tab=" . $selectedRepoKey . "&file=" . urlencode($cleanFilename) . ")";
        }, $currentContent);
        
        $currentContent = preg_replace_callback('/^(#{1,6})\s+(.+)$/m', function($matches) {
            $level = strlen($matches[1]);
            $text = trim($matches[2]);
            $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($text, '-')));
            return $matches[1] . ' <span id="' . $id . '">' . $text . '</span>';
        }, $currentContent);
        
        $currentHeadings = extractHeadings($currentContent);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $selectedRepoKey ? $repos[$selectedRepoKey]["title"] . " - Mappls Documentation" : "Mappls API Documentation"; ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-color: #ff6b35;
            --primary-dark: #e85a2b;
            --secondary-color: #2d3748;
            --accent-color: #4299e1;
            --bg-primary: #ffffff;
            --bg-secondary: #f8fafc;
            --bg-tertiary: #edf2f7;
            --text-primary: #2d3748;
            --text-secondary: #718096;
            --text-muted: #a0aec0;
            --border-color: #e2e8f0;
            --border-light: #f1f5f9;
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --gradient-primary: linear-gradient(135deg, #ff6b35 0%, #f093fb 100%);
            --gradient-secondary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Header Styles */
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border-light);
            position: sticky;
            top: 0;
            z-index: 1000;
            transition: all 0.3s ease;
        }

        .header-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 72px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .logo img {
            height: 32px;
            width: auto;
        }

        .nav-tabs {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-tab {
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--text-secondary);
            font-weight: 500;
            font-size: 14px;
            transition: all 0.2s ease;
        }

        .nav-tab:hover {
            color: var(--primary-color);
            background: rgba(255, 107, 53, 0.1);
        }

        .nav-tab.active {
            color: var(--primary-color);
            background: rgba(255, 107, 53, 0.1);
        }

        .search-container {
            position: relative;
            width: 300px;
        }

        .search-input {
            width: 100%;
            padding: 12px 16px 12px 44px;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            font-size: 14px;
            background: var(--bg-secondary);
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 53, 0.1);
            background: white;
        }

        .search-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            max-height: 400px;
            overflow-y: auto;
            z-index: 1001;
            margin-top: 4px;
            display: none;
        }

        .search-result {
            padding: 12px 16px;
            cursor: pointer;
            border-bottom: 1px solid var(--border-light);
        }

        .search-result:hover {
            background: var(--bg-secondary);
        }

        .search-result:last-child {
            border-bottom: none;
        }

        .search-result-title {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .search-result-path {
            font-size: 12px;
            color: var(--text-muted);
        }

        /* Main Layout - Always show 3 columns */
        .main-layout {
            display: flex;
            min-height: calc(100vh - 72px);
            max-width: none;
            margin: 0;
        }

        /* Left Sidebar - Always visible */
        .sidebar {
            width: 280px;
            min-width: 280px;
            background: var(--bg-secondary);
            border-right: 1px solid var(--border-light);
            overflow-y: auto;
            height: calc(100vh - 72px);
            position: sticky;
            top: 72px;
        }

        .sidebar-header {
            padding: 24px;
            border-bottom: 1px solid var(--border-light);
            background: white;
        }

        .sidebar-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 8px;
        }

        .filter-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            background: white;
        }

        .filter-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 2px rgba(255, 107, 53, 0.1);
        }

        .nav-section {
            padding: 16px 0;
        }

        .nav-section-title {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0 24px 12px;
        }

        .nav-list {
            list-style: none;
        }

        .nav-item {
            margin: 2px 16px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s ease;
        }

        .nav-link:hover {
            background: rgba(255, 107, 53, 0.1);
            color: var(--primary-color);
        }

        .nav-link.active {
            background: var(--primary-color);
            color: white;
            font-weight: 600;
        }

        .repo-link {
            display: block;
            padding: 16px 24px;
            text-decoration: none;
            color: var(--text-primary);
            font-weight: 600;
            border-bottom: 1px solid var(--border-light);
            transition: all 0.2s ease;
        }

        .repo-link:hover {
            background: rgba(255, 107, 53, 0.05);
            color: var(--primary-color);
        }

        /* Content Area - Always in the middle */
        .content-wrapper {
            flex: 1;
            background: white;
            min-width: 0;
        }

        .main-content {
            padding: 32px;
            max-width: none;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            color: var(--text-muted);
        }

        .breadcrumb a {
            color: var(--primary-color);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .breadcrumb-separator {
            color: var(--text-muted);
        }

        .welcome-screen {
            text-align: center;
            padding: 80px 32px;
        }

        .welcome-title {
            font-size: 48px;
            font-weight: 700;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 16px;
        }

        .welcome-subtitle {
            font-size: 20px;
            color: var(--text-secondary);
            margin-bottom: 48px;
        }

        .repo-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            max-width: 800px;
            margin: 0 auto;
        }

        .repo-card {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 32px;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .repo-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: rgba(255, 107, 53, 0.2);
        }

        .repo-card-title {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 12px;
        }

        .repo-card-description {
            color: var(--text-secondary);
            line-height: 1.6;
        }

        /* Table of Contents - Always visible on the right */
        .toc-sidebar {
            width: 280px;
            min-width: 280px;
            border-left: 1px solid var(--border-light);
            background: var(--bg-secondary);
            padding: 32px 0;
            height: calc(100vh - 72px);
            overflow-y: auto;
            position: sticky;
            top: 72px;
        }

        .toc-wrapper {
            padding: 0 24px;
        }

        .toc-title {
            font-size: 12px;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 16px;
        }

        .toc-list {
            list-style: none;
        }

        .toc-item {
            margin-bottom: 8px;
        }

        .toc-link {
            display: block;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 14px;
            transition: all 0.2s ease;
            border-left: 2px solid transparent;
        }

        .toc-link:hover {
            background: rgba(255, 107, 53, 0.1);
            color: var(--primary-color);
            border-left-color: var(--primary-color);
        }

        .toc-item.level-2 .toc-link {
            padding-left: 20px;
            font-size: 13px;
        }

        .toc-item.level-3 .toc-link {
            padding-left: 28px;
            font-size: 12px;
        }

        .toc-item.level-4 .toc-link {
            padding-left: 36px;
            font-size: 12px;
        }

        /* Markdown Content */
        .markdown-content {
            line-height: 1.7;
        }

        .markdown-content h1 {
            font-size: 32px;
            font-weight: 700;
            color: var(--text-primary);
            margin: 32px 0 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--border-light);
        }

        .markdown-content h2 {
            font-size: 24px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 28px 0 16px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-light);
        }

        .markdown-content h3 {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 24px 0 12px;
        }

        .markdown-content h4 {
            font-size: 18px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 20px 0 8px;
        }

        .markdown-content h5, .markdown-content h6 {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 16px 0 8px;
        }

        .markdown-content p {
            margin-bottom: 16px;
            color: var(--text-secondary);
        }

        .markdown-content ul, .markdown-content ol {
            margin-bottom: 16px;
            padding-left: 24px;
        }

        .markdown-content li {
            margin-bottom: 8px;
            color: var(--text-secondary);
        }

        .markdown-content code {
            background: var(--bg-tertiary);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: 'Monaco', 'Consolas', monospace;
            font-size: 14px;
            color: var(--primary-color);
        }

        .markdown-content pre {
            background: var(--secondary-color);
            color: #f8f8f2;
            padding: 20px;
            border-radius: 12px;
            overflow-x: auto;
            margin: 20px 0;
            box-shadow: var(--shadow-md);
        }

        .markdown-content pre code {
            background: none;
            padding: 0;
            color: inherit;
        }

        .markdown-content blockquote {
            border-left: 4px solid var(--primary-color);
            background: rgba(255, 107, 53, 0.05);
            padding: 16px 20px;
            margin: 20px 0;
            border-radius: 0 8px 8px 0;
        }

        .markdown-content a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
        }

        .markdown-content a:hover {
            text-decoration: underline;
        }

        .markdown-content table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .markdown-content th {
            background: var(--bg-tertiary);
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-primary);
        }

        .markdown-content td {
            padding: 12px;
            border-bottom: 1px solid var(--border-light);
            color: var(--text-secondary);
        }

        .markdown-content tr:last-child td {
            border-bottom: none;
        }

        /* Loading States */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 107, 53, 0.3);
            border-radius: 50%;
            border-top-color: var(--primary-color);
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .loading-content {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 60px;
            color: var(--text-muted);
        }

        .slide-in {
            animation: slideIn 0.5s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Mobile Responsiveness */
        @media (max-width: 1024px) {
            .main-layout {
                flex-direction: column;
            }
            
            .sidebar, .toc-sidebar {
                position: relative;
                width: 100%;
                height: auto;
                max-height: 300px;
                top: 0;
            }
        }

        @media (max-width: 768px) {
            .header-content {
                flex-wrap: wrap;
                height: auto;
                padding: 16px;
            }
            
            .nav-tabs {
                width: 100%;
                margin-top: 16px;
                overflow-x: auto;
                gap: 4px;
            }
            
            .search-container {
                width: 200px;
            }
            
            .main-content {
                padding: 16px;
            }
            
            .welcome-title {
                font-size: 32px;
            }
            
            .repo-grid {
                grid-template-columns: 1fr;
            }
        }

        .hidden {
            display: none !important;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="header-content">
            <a href="<?php echo $baseUrl; ?>/" class="logo">
                <img src="https://developer.mappls.com/img/mappls-logo.svg" alt="Mappls API" height="32" width="121">
            </a>
            
            <div class="nav-tabs">
                <a href="<?php echo $baseUrl; ?>/" class="nav-tab <?php echo !$selectedRepoKey ? 'active' : ''; ?>">Home</a>
                <a href="<?php echo $baseUrl; ?>/?tab=web-sdk" class="nav-tab <?php echo $selectedRepoKey === 'web-sdk' ? 'active' : ''; ?>">Web SDK</a>
                <a href="<?php echo $baseUrl; ?>/?tab=android-sdk" class="nav-tab <?php echo $selectedRepoKey === 'android-sdk' ? 'active' : ''; ?>">Android SDK</a>
                <a href="<?php echo $baseUrl; ?>/?tab=ios-sdk" class="nav-tab <?php echo $selectedRepoKey === 'ios-sdk' ? 'active' : ''; ?>">iOS SDK</a>
                <a href="<?php echo $baseUrl; ?>/?tab=rest-apis" class="nav-tab <?php echo $selectedRepoKey === 'rest-apis' ? 'active' : ''; ?>">REST APIs</a>
                <a href="https://auth.mappls.com/console" target="_blank" rel="noopener noreferrer" class="nav-tab">Login</a>
                <a href="https://auth.mappls.com/console?process=signup" target="_blank" rel="noopener noreferrer" class="nav-tab" style="border: 1px solid #f18f4a; border-radius: 35px; color: #f18f4a; margin-right: 0; padding: 6px 25px;">Signup</a>
            </div>
            
            <div class="search-container">
                <span class="search-icon">🔍</span>
                <input type="text" class="search-input" id="globalSearch" placeholder="Search documentation..." onkeyup="performSearch()" />
                <div id="searchResults" class="search-results"></div>
            </div>
        </div>
    </header>

    <!-- Main Layout -->
    <div class="main-layout">
        <!-- Left Sidebar - Always visible -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-title">
                    <?php echo $selectedRepoKey ? $repos[$selectedRepoKey]["title"] : "Repositories"; ?>
                </div>
                <?php if ($selectedRepoKey): ?>
                    <input type="text" class="filter-input" id="folderSearch" placeholder="Filter files..." onkeyup="filterFiles()" />
                <?php endif; ?>
            </div>
            
            <div class="sidebar-content">
                <?php if (!$selectedRepoKey): ?>
                    <!-- Repository List -->
                    <?php foreach ($repos as $key => $repo): ?>
                        <a href="<?php echo $baseUrl; ?>/?tab=<?php echo $key; ?>" class="repo-link">
                            <?php echo htmlspecialchars($repo["title"]); ?>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <!-- File List -->
                    <a href="<?php echo $baseUrl; ?>/" class="repo-link">← Back to Repositories</a>
                    <div class="nav-section">
                        <div class="nav-section-title">Documentation Files</div>
                        <ul class="nav-list" id="fileList">
                            <?php foreach ($currentFiles as $fileItem): ?>
                                <?php
                                $displayName = $fileItem['filename'];
                                $cleanDisplayName = preg_replace('/\.md$/i', '', $displayName);
                                $isActive = ($file === $fileItem['filename']) ? 'active' : '';
                                ?>
                                <li class="nav-item">
                                    <a href="<?php echo $baseUrl; ?>/?tab=<?php echo $selectedRepoKey; ?>&file=<?php echo urlencode($cleanDisplayName); ?>" 
                                       class="nav-link <?php echo $isActive; ?>" 
                                       onclick="loadFile('<?php echo addslashes($fileItem['filename']); ?>', event)">
                                        <?php echo htmlspecialchars($cleanDisplayName); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </nav>

        <!-- Content Wrapper - Always in the middle -->
        <div class="content-wrapper">
            <main class="main-content" id="mainContent">
                <?php if ($selectedRepoKey): ?>
                    <!-- File Content -->
                    <div class="breadcrumb">
                        <a href="<?php echo $baseUrl; ?>/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="<?php echo $baseUrl; ?>/?tab=<?php echo $selectedRepoKey; ?>"><?php echo htmlspecialchars($repos[$selectedRepoKey]["title"]); ?></a>
                        <span class="breadcrumb-separator">›</span>
                        <span><?php echo htmlspecialchars(preg_replace('/\.md$/i', '', $file)); ?></span>
                    </div>
                    <div class="markdown-content slide-in">
                        <?php echo $Parsedown->text($currentContent); ?>
                    </div>
                <?php else: ?>
                    <!-- Welcome Screen -->
                    <div class="welcome-screen slide-in">
                        <h1 class="welcome-title">Mappls API Documentation</h1>
                        <p class="welcome-subtitle">Explore comprehensive documentation for Mappls mapping APIs and SDKs</p>
                        <div class="repo-grid">
                            <?php foreach ($repos as $key => $repo): ?>
                                <a href="<?php echo $baseUrl; ?>/?tab=<?php echo $key; ?>" class="repo-card">
                                    <h3 class="repo-card-title"><?php echo htmlspecialchars($repo["title"]); ?></h3>
                                    <p class="repo-card-description"><?php echo htmlspecialchars($repo["description"]); ?></p>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>

        <!-- Table of Contents - Always visible on the right -->
        <aside class="toc-sidebar" id="tocSidebar">
            <?php if ($selectedRepoKey): ?>
                <div class="toc-wrapper">
                    <h6 class="toc-title">On This Page</h6>
                    <?php if (!empty($currentHeadings)): ?>
                        <ul class="toc-list">
                            <?php foreach ($currentHeadings as $heading): ?>
                                <li class="toc-item level-<?php echo $heading['level']; ?>">
                                    <a href="#<?php echo $heading['id']; ?>" class="toc-link" onclick="scrollToHeading('<?php echo $heading['id']; ?>')">
                                        <?php echo htmlspecialchars($heading['text']); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="toc-wrapper">
                    <h6 class="toc-title">Quick Start</h6>
                    <ul class="toc-list">
                        <li class="toc-item"><a href="#" class="toc-link">Getting Started</a></li>
                        <li class="toc-item"><a href="#" class="toc-link">API Reference</a></li>
                        <li class="toc-item"><a href="#" class="toc-link">SDK Downloads</a></li>
                        <li class="toc-item"><a href="#" class="toc-link">Examples</a></li>
                    </ul>
                </div>
            <?php endif; ?>
        </aside>
    </div>

    <script>
        // Global variables populated by PHP
        let currentRepoKey = '<?php echo addslashes($selectedRepoKey); ?>';
        let currentFile = '<?php echo addslashes($file); ?>';
        let allFiles = <?php echo json_encode($currentFiles); ?>;
        let repos = <?php echo json_encode($repos); ?>;
        let baseUrl = '<?php echo addslashes($baseUrl); ?>';

        // Dynamic file loading with AJAX
        async function loadFile(fileName, event) {
            if (event) {
                event.preventDefault();
            }
            
            if (!currentRepoKey) return;
            
            // Show loading state
            const mainContent = document.getElementById('mainContent');
            const cleanFileName = fileName.replace(/\.md$/i, '');
            
            mainContent.innerHTML = `
                <div class="breadcrumb">
                    <a href="${baseUrl}/">Home</a>
                    <span class="breadcrumb-separator">›</span>
                    <a href="${baseUrl}/?tab=${currentRepoKey}">${repos[currentRepoKey].title}</a>
                    <span class="breadcrumb-separator">›</span>
                    <span>${cleanFileName}</span>
                </div>
                <div class="loading-content">
                    <div class="loading"></div>
                    <span>Loading content...</span>
                </div>`;
            
            try {
                const response = await fetch(`?ajax=1&action=getContent&tab=${currentRepoKey}&file=${encodeURIComponent(fileName)}`);
                const data = await response.json();
                
                if (data.error) {
                    throw new Error(data.error);
                }
                
                // Update main content
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="${baseUrl}/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="${baseUrl}/?tab=${currentRepoKey}">${data.repo.title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content slide-in">
                        ${data.content}
                    </div>`;
                
                // Update TOC
                updateTOC(data.headings);
                
                // Update active file in sidebar
                updateActiveFile(fileName);
                
                // Update current file
                currentFile = fileName;
                
                // Update URL
                window.history.pushState(null, '', `${baseUrl}/?tab=${currentRepoKey}&file=${cleanFileName}`);
                
            } catch (error) {
                console.error('Error loading file:', error);
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="${baseUrl}/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="${baseUrl}/?tab=${currentRepoKey}">${repos[currentRepoKey].title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content">
                        <h1>Error Loading Content</h1>
                        <p>Could not load the requested documentation file: ${error.message}</p>
                    </div>`;
            }
        }

        // Update table of contents
        function updateTOC(headings) {
            const tocSidebar = document.getElementById('tocSidebar');
            
            let tocHTML = `
                <div class="toc-wrapper">
                    <h6 class="toc-title">On This Page</h6>`;
            
            if (headings && headings.length > 0) {
                tocHTML += '<ul class="toc-list">';
                headings.forEach(heading => {
                    tocHTML += `
                        <li class="toc-item level-${heading.level}">
                            <a href="#${heading.id}" class="toc-link" onclick="scrollToHeading('${heading.id}')">
                                ${heading.text}
                            </a>
                        </li>`;
                });
                tocHTML += '</ul>';
            } else {
                tocHTML += '<p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>';
            }
            
            tocHTML += '</div>';
            tocSidebar.innerHTML = tocHTML;
        }

        // Update active file in sidebar
        function updateActiveFile(fileName) {
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.classList.remove('active');
                if (link.onclick && link.onclick.toString().includes(fileName)) {
                    link.classList.add('active');
                }
            });
        }

        // Scroll to heading
        function scrollToHeading(id) {
            const element = document.getElementById(id);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        // Search functionality
        async function performSearch() {
            const query = document.getElementById('globalSearch').value.trim();
            const resultsDiv = document.getElementById('searchResults');
            
            if (query.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }
            
            resultsDiv.innerHTML = '<div class="search-result">Searching...</div>';
            resultsDiv.style.display = 'block';
            
            let results = [];
            
            // Search repositories
            Object.keys(repos).forEach(key => {
                const repo = repos[key];
                const repoTitle = repo.title;
                const description = repo.description;
                
                if (repoTitle.toLowerCase().includes(query.toLowerCase()) ||
                    description.toLowerCase().includes(query.toLowerCase())) {
                    results.push({
                        title: repoTitle,
                        path: 'Repository',
                        url: `${baseUrl}/?tab=${key}`,
                        score: 10
                    });
                }
            });
            
            // Search current repo files if a repo is selected
            if (currentRepoKey && allFiles) {
                allFiles.forEach(file => {
                    const fileName = file.filename;
                    const cleanFileName = fileName.replace(/\.md$/i, '');
                    
                    if (cleanFileName.toLowerCase().includes(query.toLowerCase())) {
                        results.push({
                            title: cleanFileName,
                            path: file.path,
                            url: `${baseUrl}/?tab=${currentRepoKey}&file=${cleanFileName}`,
                            score: cleanFileName.toLowerCase() === query.toLowerCase() ? 9 : 7,
                            action: () => loadFile(fileName)
                        });
                    }
                });
            }
            
            // Sort results by score
            results.sort((a, b) => b.score - a.score);
            
            displaySearchResults(results.slice(0, 10));
        }

        // Display search results
        function displaySearchResults(results) {
            const resultsDiv = document.getElementById('searchResults');
            
            if (results.length === 0) {
                resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
            } else {
                resultsDiv.innerHTML = results.map((result, index) => `
                    <div class="search-result" onclick="executeSearchAction(${index})">
                        <div class="search-result-title">${result.title}</div>
                        <div class="search-result-path">${result.path}</div>
                    </div>
                `).join('');
                
                // Store results for action execution
                window.currentSearchResults = results;
            }
            
            resultsDiv.style.display = 'block';
        }

        // Execute search result action
        function executeSearchAction(index) {
            const result = window.currentSearchResults[index];
            if (result) {
                if (result.action) {
                    result.action();
                } else if (result.url && result.url !== '#') {
                    window.location.href = result.url;
                }
                document.getElementById('searchResults').style.display = 'none';
                document.getElementById('globalSearch').value = '';
            }
        }

        // Filter files in sidebar
        function filterFiles() {
            const query = document.getElementById('folderSearch').value.toLowerCase();
            const fileItems = document.querySelectorAll('#fileList .nav-item');
            
            fileItems.forEach(item => {
                const fileName = item.textContent.toLowerCase();
                if (fileName.includes(query)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            const searchContainer = document.querySelector('.search-container');
            const resultsDiv = document.getElementById('searchResults');
            
            if (searchContainer && !searchContainer.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });

        // Handle search on Enter key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'globalSearch') {
                const results = document.querySelectorAll('.search-result');
                if (results.length > 0) {
                    results[0].click();
                }
            }
        });

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function(e) {
            location.reload();
        });

        //                     url: `${baseUrl}/?tab=${currentRepoKey}&file=${cleanFileName}`,
        //                     score: cleanFileName.toLowerCase() === query.toLowerCase() ? 9 : 7,
        //                     action: () => loadFile(fileName)
        //                 });
        //             }
        //         });
        //     }
            
        //     // Sort results by score
        //     results.sort((a, b) => b.score - a.score);
            
        //     displaySearchResults(results.slice(0, 10));
        // },
        //                     url: `${baseUrl}/${currentRepoKey}/${cleanFileName}`,
        //                     score: cleanFileName.toLowerCase() === query.toLowerCase() ? 9 : 7,
        //                     action: () => loadFile(fileName)
        //                 });
        //             }
        //         });
        //     }
            
        //     // Sort results by score
        //     results.sort((a, b) => b.score - a.score);
            
        //     displaySearchResults(results.slice(0, 10));
        // }

        // Display search results
        function displaySearchResults(results) {
            const resultsDiv = document.getElementById('searchResults');
            
            if (results.length === 0) {
                resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
            } else {
                resultsDiv.innerHTML = results.map((result, index) => `
                    <div class="search-result" onclick="executeSearchAction(${index})">
                        <div class="search-result-title">${result.title}</div>
                        <div class="search-result-path">${result.path}</div>
                    </div>
                `).join('');
                
                // Store results for action execution
                window.currentSearchResults = results;
            }
            
            resultsDiv.style.display = 'block';
        }

        // Execute search result action
        function executeSearchAction(index) {
            const result = window.currentSearchResults[index];
            if (result) {
                if (result.action) {
                    result.action();
                } else if (result.url && result.url !== '#') {
                    window.location.href = result.url;
                }
                document.getElementById('searchResults').style.display = 'none';
                document.getElementById('globalSearch').value = '';
            }
        }

        // Filter files in sidebar
        function filterFiles() {
            const query = document.getElementById('folderSearch').value.toLowerCase();
            const fileItems = document.querySelectorAll('#fileList .nav-item');
            
            fileItems.forEach(item => {
                const fileName = item.textContent.toLowerCase();
                if (fileName.includes(query)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            const searchContainer = document.querySelector('.search-container');
            const resultsDiv = document.getElementById('searchResults');
            
            if (searchContainer && !searchContainer.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });

        // Handle search on Enter key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'globalSearch') {
                const results = document.querySelectorAll('.search-result');
                if (results.length > 0) {
                    results[0].click();
                }
            }
        });

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function(e) {
            location.reload();
        });
            
            
            if (!currentRepoKey) return;
            
            // Show loading state
            const mainContent = document.getElementById('mainContent');
            const cleanFileName = fileName.replace(/\.md$/i, '');
            
            mainContent.innerHTML = `
                <div class="breadcrumb">
                    <a href="${baseUrl}/">Home</a>
                    <span class="breadcrumb-separator">›</span>
                    <a href="${baseUrl}/${currentRepoKey}">${repos[currentRepoKey].title}</a>
                    <span class="breadcrumb-separator">›</span>
                    <span>${cleanFileName}</span>
                </div>
                <div class="loading-content">
                    <div class="loading"></div>
                    <span>Loading content...</span>
                </div>`;
            
            try {
                const response = await fetch(`?ajax=1&action=getContent&repo=${currentRepoKey}&file=${encodeURIComponent(fileName)}`);
                const data = await response.json();
                
                if (data.error) {
                    throw new Error(data.error);
                }
                
                // Update main content
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="${baseUrl}/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="${baseUrl}/${currentRepoKey}">${data.repo.title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content slide-in">
                        ${data.content}
                    </div>`;
                
                // Update TOC
                updateTOC(data.headings);
                
                // Update active file in sidebar
                updateActiveFile(fileName);
                
                // Update current file
                currentFile = fileName;
                
                // Update URL
                window.history.pushState(null, '', `${baseUrl}/${currentRepoKey}/${cleanFileName}`);
                
            } catch (error) {
                console.error('Error loading file:', error);
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="${baseUrl}/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="${baseUrl}/${currentRepoKey}">${repos[currentRepoKey].title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content">
                        <h1>Error Loading Content</h1>
                        <p>Could not load the requested documentation file: ${error.message}</p>
                    </div>`;
            }
        

        // Update table of contents
        function updateTOC(headings) {
            const tocSidebar = document.getElementById('tocSidebar');
            
            let tocHTML = `
                <div class="toc-wrapper">
                    <h6 class="toc-title">On This Page</h6>`;
            
            if (headings && headings.length > 0) {
                tocHTML += '<ul class="toc-list">';
                headings.forEach(heading => {
                    tocHTML += `
                        <li class="toc-item level-${heading.level}">
                            <a href="#${heading.id}" class="toc-link" onclick="scrollToHeading('${heading.id}')">
                                ${heading.text}
                            </a>
                        </li>`;
                });
                tocHTML += '</ul>';
            } else {
                tocHTML += '<p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>';
            }
            
            tocHTML += '</div>';
            tocSidebar.innerHTML = tocHTML;
        }

        // Update active file in sidebar
        function updateActiveFile(fileName) {
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.classList.remove('active');
                if (link.onclick && link.onclick.toString().includes(fileName)) {
                    link.classList.add('active');
                }
            });
        }

        // Scroll to heading
        function scrollToHeading(id) {
            const element = document.getElementById(id);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        // Search functionality
        async function performSearch() {
            const query = document.getElementById('globalSearch').value.trim();
            const resultsDiv = document.getElementById('searchResults');
            
            if (query.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }
            
            resultsDiv.innerHTML = '<div class="search-result">Searching...</div>';
            resultsDiv.style.display = 'block';
            
            let results = [];
            
            // Search repositories
            Object.keys(repos).forEach(key => {
                const repo = repos[key];
                const repoTitle = repo.title;
                const description = repo.description;
                
                if (repoTitle.toLowerCase().includes(query.toLowerCase()) ||
                    description.toLowerCase().includes(query.toLowerCase())) {
                    results.push({
                        title: repoTitle,
                        path: 'Repository',
                        url: `${baseUrl}/${key}`,
                        score: 10
                    });
                }
            });
            
            // Search current repo files if a repo is selected
            if (currentRepoKey && allFiles) {
                allFiles.forEach(file => {
                    const fileName = file.filename;
                    const cleanFileName = fileName.replace(/\.md$/i, '');
                    
                    if (cleanFileName.toLowerCase().includes(query.toLowerCase())) {
                        results.push({
                            title: cleanFileName,
                            path: file.path,
                            url: `${baseUrl}/${currentRepoKey}/${cleanFileName}`,
                            score: cleanFileName.toLowerCase() === query.toLowerCase() ? 9 : 7,
                            action: () => loadFile(fileName)
                        });
                    }
                });
            }
            
            // Sort results by score
            results.sort((a, b) => b.score - a.score);
            
            displaySearchResults(results.slice(0, 10));
        }

        // Display search results
        function displaySearchResults(results) {
            const resultsDiv = document.getElementById('searchResults');
            
            if (results.length === 0) {
                resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
            } else {
                resultsDiv.innerHTML = results.map((result, index) => `
                    <div class="search-result" onclick="executeSearchAction(${index})">
                        <div class="search-result-title">${result.title}</div>
                        <div class="search-result-path">${result.path}</div>
                    </div>
                `).join('');
                
                // Store results for action execution
                window.currentSearchResults = results;
            }
            
            resultsDiv.style.display = 'block';
        }

        // Execute search result action
        function executeSearchAction(index) {
            const result = window.currentSearchResults[index];
            if (result) {
                if (result.action) {
                    result.action();
                } else if (result.url && result.url !== '#') {
                    window.location.href = result.url;
                }
                document.getElementById('searchResults').style.display = 'none';
                document.getElementById('globalSearch').value = '';
            }
        }

        // Filter files in sidebar
        function filterFiles() {
            const query = document.getElementById('folderSearch').value.toLowerCase();
            const fileItems = document.querySelectorAll('#fileList .nav-item');
            
            fileItems.forEach(item => {
                const fileName = item.textContent.toLowerCase();
                if (fileName.includes(query)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            const searchContainer = document.querySelector('.search-container');
            const resultsDiv = document.getElementById('searchResults');
            
            if (searchContainer && !searchContainer.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });

        // Handle search on Enter key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'globalSearch') {
                const results = document.querySelectorAll('.search-result');
                if (results.length > 0) {
                    results[0].click();
                }
            }
        });

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function(e) {
            location.reload();
        });
            
            if (!currentRepoKey) return;
            
            // Show loading state
            const mainContent = document.getElementById('mainContent');
            const cleanFileName = fileName.replace(/\.md$/i, '');
            
            mainContent.innerHTML = `
                <div class="breadcrumb">
                    <a href="/">Home</a>
                    <span class="breadcrumb-separator">›</span>
                    <a href="/${currentRepoKey}">${repos[currentRepoKey].title}</a>
                    <span class="breadcrumb-separator">›</span>
                    <span>${cleanFileName}</span>
                </div>
                <div class="loading-content">
                    <div class="loading"></div>
                    <span>Loading content...</span>
                </div>`;
            
            try {
                const response = await fetch(`?ajax=1&action=getContent&repo=${currentRepoKey}&file=${encodeURIComponent(fileName)}`);
                const data = await response.json();
                
                if (data.error) {
                    throw new Error(data.error);
                }
                
                // Update main content
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="/${currentRepoKey}">${data.repo.title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content slide-in">
                        ${data.content}
                    </div>`;
                
                // Update TOC
                updateTOC(data.headings);
                
                // Update active file in sidebar
                updateActiveFile(fileName);
                
                // Update current file
                currentFile = fileName;
                
                // Update URL
                window.history.pushState(null, '', `/${currentRepoKey}/${cleanFileName}`);
                
            } catch (error) {
                console.error('Error loading file:', error);
                mainContent.innerHTML = `
                    <div class="breadcrumb">
                        <a href="/">Home</a>
                        <span class="breadcrumb-separator">›</span>
                        <a href="/${currentRepoKey}">${repos[currentRepoKey].title}</a>
                        <span class="breadcrumb-separator">›</span>
                        <span>${cleanFileName}</span>
                    </div>
                    <div class="markdown-content">
                        <h1>Error Loading Content</h1>
                        <p>Could not load the requested documentation file: ${error.message}</p>
                    </div>`;
            }
        

        // Update table of contents
        function updateTOC(headings) {
            const tocSidebar = document.getElementById('tocSidebar');
            
            let tocHTML = `
                <div class="toc-wrapper">
                    <h6 class="toc-title">On This Page</h6>`;
            
            if (headings && headings.length > 0) {
                tocHTML += '<ul class="toc-list">';
                headings.forEach(heading => {
                    tocHTML += `
                        <li class="toc-item level-${heading.level}">
                            <a href="#${heading.id}" class="toc-link" onclick="scrollToHeading('${heading.id}')">
                                ${heading.text}
                            </a>
                        </li>`;
                });
                tocHTML += '</ul>';
            } else {
                tocHTML += '<p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>';
            }
            
            tocHTML += '</div>';
            tocSidebar.innerHTML = tocHTML;
        }

        // Update active file in sidebar
        function updateActiveFile(fileName) {
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.classList.remove('active');
                if (link.onclick && link.onclick.toString().includes(fileName)) {
                    link.classList.add('active');
                }
            });
        }

        // Scroll to heading
        function scrollToHeading(id) {
            const element = document.getElementById(id);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        // Search functionality
        async function performSearch() {
            const query = document.getElementById('globalSearch').value.trim();
            const resultsDiv = document.getElementById('searchResults');
            
            if (query.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }
            
            resultsDiv.innerHTML = '<div class="search-result">Searching...</div>';
            resultsDiv.style.display = 'block';
            
            let results = [];
            
            // Search repositories
            Object.keys(repos).forEach(key => {
                const repo = repos[key];
                const repoTitle = repo.title;
                const description = repo.description;
                
                if (repoTitle.toLowerCase().includes(query.toLowerCase()) ||
                    description.toLowerCase().includes(query.toLowerCase())) {
                    results.push({
                        title: repoTitle,
                        path: 'Repository',
                        url: `/${key}`,
                        score: 10
                    });
                }
            });
            
            // Search current repo files if a repo is selected
            if (currentRepoKey && allFiles) {
                allFiles.forEach(file => {
                    const fileName = file.filename;
                    const cleanFileName = fileName.replace(/\.md$/i, '');
                    
                    if (cleanFileName.toLowerCase().includes(query.toLowerCase())) {
                        results.push({
                            title: cleanFileName,
                            path: file.path,
                            url: `/${currentRepoKey}/${cleanFileName}`,
                            score: cleanFileName.toLowerCase() === query.toLowerCase() ? 9 : 7,
                            action: () => loadFile(fileName)
                        });
                    }
                });
            }
            
            // Sort results by score
            results.sort((a, b) => b.score - a.score);
            
            displaySearchResults(results.slice(0, 10));
        }

        // Display search results
        function displaySearchResults(results) {
            const resultsDiv = document.getElementById('searchResults');
            
            if (results.length === 0) {
                resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
            } else {
                resultsDiv.innerHTML = results.map((result, index) => `
                    <div class="search-result" onclick="executeSearchAction(${index})">
                        <div class="search-result-title">${result.title}</div>
                        <div class="search-result-path">${result.path}</div>
                    </div>
                `).join('');
                
                // Store results for action execution
                window.currentSearchResults = results;
            }
            
            resultsDiv.style.display = 'block';
        }

        // Execute search result action
        function executeSearchAction(index) {
            const result = window.currentSearchResults[index];
            if (result) {
                if (result.action) {
                    result.action();
                } else if (result.url && result.url !== '#') {
                    window.location.href = result.url;
                }
                document.getElementById('searchResults').style.display = 'none';
                document.getElementById('globalSearch').value = '';
            }
        }

        // Filter files in sidebar
        function filterFiles() {
            const query = document.getElementById('folderSearch').value.toLowerCase();
            const fileItems = document.querySelectorAll('#fileList .nav-item');
            
            fileItems.forEach(item => {
                const fileName = item.textContent.toLowerCase();
                if (fileName.includes(query)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            const searchContainer = document.querySelector('.search-container');
            const resultsDiv = document.getElementById('searchResults');
            
            if (searchContainer && !searchContainer.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });

        // Handle search on Enter key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'globalSearch') {
                const results = document.querySelectorAll('.search-result');
                if (results.length > 0) {
                    results[0].click();
                }
            }
        });

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function(e) {
            location.reload();
        });
    </script>
</body>
</html>