<?php

declare(strict_types=1);

set_time_limit(120);

if (file_exists(dirname(__DIR__) . '/env.php')) {
    /** @psalm-suppress MissingFile */
    include_once dirname(__DIR__) . '/env.php';
}
require_once __DIR__ . '/includes/PublicConfig.php';
enforce_public_request_configuration(is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : null);
send_configured_cors_header(is_string($_SERVER['HTTP_ORIGIN'] ?? null) ? $_SERVER['HTTP_ORIGIN'] : null);

require_once __DIR__ . '/includes/setup.php';
require_once __DIR__ . '/includes/request_security.php';

if (isset($argv[1])) {
    $pages = $argv[1];
    if (in_array($pages, ['page_list.txt', 'page_list2.txt'], true)) {
        $pages = (string) file_get_contents($pages);
        $pages = mb_check_encoding($pages, 'UTF-8')
            ? mb_trim($pages)
            : mb_trim($pages, " \t\n\r\0\x0B", '8bit');
    }
    $from_get = false;
} elseif (isset($_POST["page"])) {
    $pages = $_POST["page"];
    if (!is_string($pages)) {
        bot_html_header();
        report_warning('Non-string found in POST for page.');
        bot_html_footer();
        exit(0);
    }
    $from_get = false;
} elseif (isset($_GET["page"])) {
    $pages = $_GET["page"];
    if (!is_string($pages)) {
        bot_html_header();
        report_warning('Non-string found in GET for page.');
        bot_html_footer();
        exit(0);
    }
    if (!mb_check_encoding($pages, 'UTF-8')) {
        http_response_code(400);
        bot_html_header();
        report_warning('Page name is not valid UTF-8.');
        bot_html_footer();
        exit(0);
    }
    if (mb_strpos($pages, '|', 0, '8bit') !== false) {
        bot_html_header();
        report_warning('Use the webform for multiple pages.');
        bot_html_footer();
        exit(0);
    }
    $from_get = true;
} else {
    bot_html_header();
    report_warning('Nothing requested -- OR -- pages got lost during initial authorization ');
    bot_html_footer();
    exit(0);
}

if (!page_batch_input_within_limit($pages)) {
    http_response_code(413);
    bot_html_header();
    report_warning('Requested page list is too large.');
    bot_html_footer();
    exit(0);
}

// Only web requests need a session, and only after validating the page list.
$csrf_token = '';
if (PHP_SAPI !== 'cli') {
    session_start(public_session_start_options());
    $csrf_token = ensure_session_csrf_token($_SESSION);
    session_write_close();
}

if ($from_get) {
    // Authenticate while REQUEST_URI still contains the GET action. OAuth can then return here
    // before the action is converted to a confirmed POST.
    $request_uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : null;
    $automated_tools_request = WikipediaBot::is_automated_tools_request($request_uri);
    if ($automated_tools_request) {
        // This authentication path renders a warning instead of redirecting, so it needs
        // the document header before WikipediaBot can emit its warning and footer.
        bot_html_header();
    }
    $api = new WikipediaBot();
    unset($api);
    if (!$automated_tools_request) {
        bot_html_header();
    }
    $fields = process_page_confirmation_fields($pages, $_GET);
    echo post_confirmation_form('process_page.php', $fields, $csrf_token, 'Process page');
    bot_html_footer();
    exit(0);
}
unset($from_get);

bot_admission_buffer_start();
bot_html_header();

if (!isset($argv[1]) && !request_has_valid_post_csrf($_SERVER, $_POST, $_SESSION)) {
    http_response_code(403);
    report_warning('A POST request with a valid CSRF token is required.');
    bot_html_footer();
    exit(0);
}

$api = new WikipediaBot(oauth_form_request('process_page.php', $pages, $_POST));

check_blocked();

$request_edit = $_POST['edit'] ?? null;
if (!is_string($request_edit) || $request_edit === '') {
    $request_edit = null;
}
if (HTML_OUTPUT) {
    $edit_summary_end = process_page_edit_summary_end($api->get_the_user(), true, $request_edit);
} else {
    $edit_summary_end = process_page_edit_summary_end("", false, $request_edit);
}

$pages_to_do = array_unique(explode('|', $pages));
unset($pages);
unset($_GET, $_POST, $_REQUEST); // Memory minimize

edit_a_list_of_pages($pages_to_do, $api, $edit_summary_end, big_run_type_from_edit($request_edit));
