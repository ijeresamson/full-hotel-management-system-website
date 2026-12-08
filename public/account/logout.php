<?php
require __DIR__ . '/../../includes/bootstrap.php';
guest_logout_session();
redirect(url('index.php'));
