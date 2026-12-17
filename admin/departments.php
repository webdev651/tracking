<?php
/**
 * Department Management
 */
$CATALOG = [
    'active' => 'departments', 'title' => 'Department Management', 'singular' => 'Department',
    'icon' => 'fa-building-columns', 'resource' => 'departments',
    'subtitle' => 'Departments are offered to teachers at registration and organize attendance reports.',
    'columns' => [
        ['label' => 'Code', 'key' => 'code'],
        ['label' => 'Active Teachers', 'key' => 'active_teachers'],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Department Name', 'required' => true],
        ['name' => 'code', 'label' => 'Code (e.g. MATH)'],
    ],
];
require __DIR__ . '/_catalog_page.php';
