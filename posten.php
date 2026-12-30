<?php

function sanitizeInput($input, $multiline = false) {

    // Several lines: one kind of line break, "\n", before anything is removed
    if ($multiline) {
        $input = str_replace(["\r\n", "\r"], "\n", $input);
    }

    $tag   = '/<[a-z\/!?][^<>]*>/i';
    $input = preg_replace($tag, '', $input);
    if (preg_match($tag, $input)) {
        $input = strip_tags($input);
    }

    // Combine "e" + separate accent into a single "é" (requires the intl extension)
    if (class_exists('Normalizer')) {
        $input = Normalizer::normalize($input, Normalizer::FORM_C) ?: $input;
    }

    // Printable ASCII + all Latin-script letters (é, ä, ö, ü, ñ, æ, ø, å ...), and "\n" when the text has several lines
    $keep  = $multiline ? '\x20-\x7E\n\p{Latin}' : '\x20-\x7E\p{Latin}';
    $input = preg_replace('/[^' . $keep . ']/u', '', $input) ?? '';
    // Quotes and backslash: nothing left that can break out of a quoted SQL string
    $input = str_replace(["'", '"', '`', '\\'], '', $input);
    return trim($input);

}

function escapeHTMLoutput($text): string {

    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

}

$postcodein = $_GET["postcode"];
$postcode = sanitizeInput($postcodein);

function formatDate($dateString) {
    $dateObject = new DateTime($dateString);
    return $dateObject->format('D j M Y');
}

function checkPosten($postcode) {

    // Headers
    $headers0 = [
        "User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/111.0.0.0 Safari/537.36"
    ];

    // Start Session
    $session = curl_init();

    // Load Posten Website to get URL and API token
    $start_url = "https://www.posten.no/levering-av-post";
    $start_payload = [];

    curl_setopt($session, CURLOPT_URL, $start_url);
    curl_setopt($session, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($session, CURLOPT_HTTPHEADER, $headers0);
    curl_setopt($session, CURLOPT_ENCODING , "gzip");
    $start_response = curl_exec($session);

    $httpCode = curl_getinfo($session, CURLINFO_HTTP_CODE);
    // Check if the response code is 200
    if ($httpCode == 200) {
        //echo "Response code is 200. Success!";
    } else {
        echo "Error: " . $httpCode . " when attempting to connect to " . $start_url;
        exit;
    }

    // The closing quote right after "delivery-days" excludes "delivery-days-pip" (packages)
    if (!preg_match('/"serviceUrl":"([^"]*\/delivery-days)"/', $start_response, $serviceUrlMatches)) {
        echo "Error: serviceUrl for letter delivery not found on " . $start_url;
        exit;
    }
    $serviceUrl = ltrim($serviceUrlMatches[1], '/');

    // apiKey removed from Posten API
    //preg_match('/"apiKey":"([^"]*)"/', $start_response, $apiKeyMatches);
    //$apiKey = $apiKeyMatches[1];

    // Check post code and delivery days
    $headers1 = [
        "User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/111.0.0.0 Safari/537.36",
        //"kp-api-token: " . $apiKey
    ];

    $checkpostcode_url = "https://www.posten.no/" . $serviceUrl . "?postalCode=" . rawurlencode($postcode);
    $checkpostcode_payload = [];

    curl_setopt($session, CURLOPT_URL, $checkpostcode_url);
    curl_setopt($session, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($session, CURLOPT_HTTPHEADER, $headers1);
    $checkpostcode_response = curl_exec($session);

    $httpCode = curl_getinfo($session, CURLINFO_HTTP_CODE);
    // Check if the response code is 200
    if ($httpCode == 200) {
        //echo "Response code is 200. Success!";
    } else {
        echo "Error: " . $httpCode . " when attempting to connect to " . escapeHTMLoutput($checkpostcode_url);
        exit;
    }
    
    $deliveryjson = json_decode($checkpostcode_response, true);
    $delivery0 = $deliveryjson["delivery_dates"][0];
    $delivery1 = $deliveryjson["delivery_dates"][1];
    $delivery2 = $deliveryjson["delivery_dates"][2];
    $delivery3 = $deliveryjson["delivery_dates"][3];
    $delivery4 = $deliveryjson["delivery_dates"][4];

    # Format Dates
    $delivery0_formatted = formatDate($delivery0);
    $delivery1_formatted = formatDate($delivery1);
    $delivery2_formatted = formatDate($delivery2);
    $delivery3_formatted = formatDate($delivery3);
    $delivery4_formatted = formatDate($delivery4);

    $postentoday = 0;
    $today = date("Y-m-d");
    if ($delivery0 === $today) {
        $postentoday = 1;
    }

    return [$postentoday, $delivery0, $delivery1, $delivery2, $delivery3, $delivery4, $delivery0_formatted, $delivery1_formatted, $delivery2_formatted, $delivery3_formatted, $delivery4_formatted];
}

?>

<?php

list($postentoday, $delivery0, $delivery1, $delivery2, $delivery3, $delivery4, $delivery0_formatted, $delivery1_formatted, $delivery2_formatted, $delivery3_formatted, $delivery4_formatted) = checkPosten($postcode);

// Create an associative array with the results
$result = [
    "postentoday" => $postentoday,
    "delivery0" => $delivery0,
    "delivery1" => $delivery1,
    "delivery2" => $delivery2,
    "delivery3" => $delivery3,
    "delivery4" => $delivery4,
    "delivery0_formatted" => $delivery0_formatted,
    "delivery1_formatted" => $delivery1_formatted,
    "delivery2_formatted" => $delivery2_formatted,
    "delivery3_formatted" => $delivery3_formatted,
    "delivery4_formatted" => $delivery4_formatted
];

echo json_encode($result, JSON_PRETTY_PRINT);

?>
