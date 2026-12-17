<?php
/**
 * Subject Management
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');

// Load departments first for the select options
$deptOptions = getDbConnection()->query("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name")->fetchAll();

$CATALOG = [
    'active' => 'subjects', 'title' => 'Subject Management', 'singular' => 'Subject',
    'icon' => 'fa-book', 'resource' => 'subjects',
    'subtitle' => 'Subjects are assigned to teachers and used in class assignments and attendance records.',
    'columns' => [
        ['label' => 'Code', 'key' => 'code'],
        ['label' => 'Units', 'key' => 'units'],
        ['label' => 'Department', 'key' => 'department_name'],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Subject Name', 'required' => true],
        ['name' => 'code', 'label' => 'Subject Code', 'required' => true],
        ['name' => 'units', 'label' => 'Units', 'type' => 'number'],
        ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'options' => $deptOptions],
    ],
];
require __DIR__ . '/_catalog_page.php';
