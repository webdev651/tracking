<?php
/**
 * Room Management
 */
$CATALOG = [
    'active' => 'rooms', 'title' => 'Room Management', 'singular' => 'Room',
    'icon' => 'fa-door-open', 'resource' => 'rooms',
    'subtitle' => 'Rooms are assigned to class schedules and shown in attendance records.',
    'columns' => [
        ['label' => 'Building', 'key' => 'building'],
        ['label' => 'Capacity', 'key' => 'capacity'],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Room Name', 'required' => true],
        ['name' => 'building', 'label' => 'Building'],
        ['name' => 'capacity', 'label' => 'Capacity', 'type' => 'number'],
    ],
];
require __DIR__ . '/_catalog_page.php';
