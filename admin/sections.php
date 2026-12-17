<?php
/**
 * Section Management
 */
$CATALOG = [
    'active' => 'sections', 'title' => 'Section Management', 'singular' => 'Section',
    'icon' => 'fa-users-line', 'resource' => 'sections',
    'subtitle' => 'Sections identify the class groups assigned to teachers.',
    'columns' => [
        ['label' => 'Grade / Year Level', 'key' => 'grade_level'],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Section Name', 'required' => true],
        ['name' => 'grade_level', 'label' => 'Grade / Year Level'],
    ],
];
require __DIR__ . '/_catalog_page.php';
