<?php
/**
 * 404 - Page Not Found
 *
 * Displayed when no route matches the requested URI.
 *
 * @package LeadManagement\Views\Partials
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Not Found</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
</head>
<body class="error-page">
    <div class="error-container">
        <h1>404</h1>
        <p>The page you're looking for doesn't exist.</p>
        <a href="<?php echo url('/'); ?>" class="btn btn-primary">Go to Dashboard</a>
    </div>
</body>
</html>
