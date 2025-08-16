<?php
/**
 * Trip Processing Script
 * 
 * Processes GPS tracking data to:
 * - Clean invalid coordinates and timestamps
 * - Sort points by timestamp
 * - Split into trips based on time gaps or distance jumps
 * - Calculate trip statistics
 * - Output to GeoJSON
 */

// Constants
const TIME_GAP_THRESHOLD = 25 * 60; // 25 minutes in seconds
const DISTANCE_JUMP_THRESHOLD = 2.0; // 2 km
const INPUT_FILE = 'points.csv';
const OUTPUT_FILE = 'trips.geojson';
const REJECTS_LOG = 'rejects.log';

// Initialize log file
file_put_contents(REJECTS_LOG, "Rejected Points Log - " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);

/**
 * Calculate distance between two points using Haversine formula
 * 
 * @param float $lat1 Latitude of point 1
 * @param float $lon1 Longitude of point 1
 * @param float $lat2 Latitude of point 2
 * @param float $lon2 Longitude of point 2
 * @return float Distance in kilometers
 */
function haversineDistance($lat1, $lon1, $lat2, $lon2) {
    // Convert latitude and longitude from degrees to radians
    $lat1 = deg2rad($lat1);
    $lon1 = deg2rad($lon1);
    $lat2 = deg2rad($lat2);
    $lon2 = deg2rad($lon2);
    
    // Haversine formula
    $dlat = $lat2 - $lat1;
    $dlon = $lon2 - $lon1;
    $a = sin($dlat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dlon / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $radius = 6371; // Earth's radius in km
    
    return $radius * $c;
}

/**
 * Validate a GPS point
 * 
 * @param array $point Point data
 * @return bool True if valid, false otherwise
 */
function isValidPoint($point) {
    // Check if all required fields exist
    if (!isset($point['lat']) || !isset($point['lon']) || !isset($point['timestamp'])) {
        return false;
    }
    
    // Validate latitude (-90 to 90)
    $lat = (float)$point['lat'];
    if ($lat < -90 || $lat > 90) {
        return false;
    }
    
    // Validate longitude (-180 to 180)
    $lon = (float)$point['lon'];
    if ($lon < -180 || $lon > 180) {
        return false;
    }
    
    // Validate timestamp
    try {
        new DateTime($point['timestamp']);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Calculate speed between two points in km/h
 * 
 * @param array $point1 First point
 * @param array $point2 Second point
 * @return float Speed in km/h or 0 if time difference is 0
 */
function calculateSpeed($point1, $point2) {
    $distance = haversineDistance($point1['lat'], $point1['lon'], $point2['lat'], $point2['lon']);
    $timestamp1 = (new DateTime($point1['timestamp']))->getTimestamp();
    $timestamp2 = (new DateTime($point2['timestamp']))->getTimestamp();
    
    $time_diff_hours = abs($timestamp2 - $timestamp1) / 3600;
    
    if ($time_diff_hours > 0) {
        return $distance / $time_diff_hours;
    }
    
    return 0;
}

/**
 * Generate a random color for a trip
 * 
 * @return string Hex color code
 */
function generateRandomColor() {
    return sprintf('#%06X', mt_rand(0, 0xFFFFFF));
}

// Read and parse CSV file
echo "Reading CSV data...\n";
$file = fopen(INPUT_FILE, 'r');
if (!$file) {
    die("Failed to open the input file.\n");
}

$header = fgetcsv($file);
$points = [];
$lineNumber = 1;

while (($row = fgetcsv($file)) !== false) {
    $lineNumber++;
    if (count($row) < count($header)) {
        file_put_contents(REJECTS_LOG, "Line $lineNumber: Insufficient columns\n", FILE_APPEND);
        continue;
    }
    
    $point = array_combine($header, $row);
    
    if (!isValidPoint($point)) {
        file_put_contents(REJECTS_LOG, "Line $lineNumber: Invalid point data: " . json_encode($point) . "\n", FILE_APPEND);
        continue;
    }
    
    // Convert lat/lon to float
    $point['lat'] = (float)$point['lat'];
    $point['lon'] = (float)$point['lon'];
    
    $points[] = $point;
}
fclose($file);

echo "Read " . count($points) . " valid points.\n";

// Sort points by timestamp
echo "Sorting points by timestamp...\n";
usort($points, function($a, $b) {
    return (new DateTime($a['timestamp']))->getTimestamp() - (new DateTime($b['timestamp']))->getTimestamp();
});

// Split into trips
echo "Splitting into trips...\n";
$trips = [];
$currentTrip = [];
$tripCounter = 0;

foreach ($points as $index => $point) {
    // Start a new trip if this is the first point
    if (empty($currentTrip)) {
        $currentTrip[] = $point;
        continue;
    }
    
    $prevPoint = $currentTrip[count($currentTrip) - 1];
    
    // Calculate time gap
    $currentTime = (new DateTime($point['timestamp']))->getTimestamp();
    $prevTime = (new DateTime($prevPoint['timestamp']))->getTimestamp();
    $timeGap = abs($currentTime - $prevTime);
    
    // Calculate distance jump
    $distance = haversineDistance($prevPoint['lat'], $prevPoint['lon'], $point['lat'], $point['lon']);
    
    // Start a new trip if time gap > 25 min or distance jump > 2km
    if ($timeGap > TIME_GAP_THRESHOLD || $distance > DISTANCE_JUMP_THRESHOLD) {
        if (count($currentTrip) > 1) { // Only create a trip if there are at least 2 points
            $tripCounter++;
            $trips["trip_$tripCounter"] = $currentTrip;
        }
        $currentTrip = [$point];
    } else {
        $currentTrip[] = $point;
    }
}

// Add the last trip if it contains at least 2 points
if (count($currentTrip) > 1) {
    $tripCounter++;
    $trips["trip_$tripCounter"] = $currentTrip;
}

echo "Found $tripCounter trips.\n";

// Calculate trip statistics
echo "Calculating trip statistics...\n";
$tripStats = [];
$tripFeatures = [];

foreach ($trips as $tripId => $tripPoints) {
    $totalDistance = 0;
    $maxSpeed = 0;
    $speeds = [];
    
    $startTime = (new DateTime($tripPoints[0]['timestamp']))->getTimestamp();
    $endTime = (new DateTime($tripPoints[count($tripPoints) - 1]['timestamp']))->getTimestamp();
    $duration = ($endTime - $startTime) / 60; // duration in minutes
    
    $coordinates = [];
    
    // Calculate total distance and collect coordinates for GeoJSON
    for ($i = 0; $i < count($tripPoints); $i++) {
        $coordinates[] = [$tripPoints[$i]['lon'], $tripPoints[$i]['lat']]; // GeoJSON uses [lon, lat] format
        
        if ($i > 0) {
            $segmentDistance = haversineDistance(
                $tripPoints[$i-1]['lat'], 
                $tripPoints[$i-1]['lon'], 
                $tripPoints[$i]['lat'], 
                $tripPoints[$i]['lon']
            );
            $totalDistance += $segmentDistance;
            
            $speed = calculateSpeed($tripPoints[$i-1], $tripPoints[$i]);
            $speeds[] = $speed;
            $maxSpeed = max($maxSpeed, $speed);
        }
    }
    
    // Calculate average speed
    $avgSpeed = (count($speeds) > 0) ? array_sum($speeds) / count($speeds) : 0;
    
    // Store statistics
    $tripStats[$tripId] = [
        'distance' => round($totalDistance, 2), // km
        'duration' => round($duration, 2), // minutes
        'avg_speed' => round($avgSpeed, 2), // km/h
        'max_speed' => round($maxSpeed, 2), // km/h
        'points' => count($tripPoints)
    ];
    
    // Create GeoJSON feature for this trip
    $tripFeatures[] = [
        'type' => 'Feature',
        'properties' => [
            'trip_id' => $tripId,
            'distance' => round($totalDistance, 2),
            'duration' => round($duration, 2),
            'avg_speed' => round($avgSpeed, 2),
            'max_speed' => round($maxSpeed, 2),
            'points' => count($tripPoints),
            'stroke' => generateRandomColor(),
            'stroke-width' => 4,
            'stroke-opacity' => 0.8
        ],
        'geometry' => [
            'type' => 'LineString',
            'coordinates' => $coordinates
        ]
    ];
}

// Create GeoJSON output
$geojson = [
    'type' => 'FeatureCollection',
    'features' => $tripFeatures
];

// Write GeoJSON to file
echo "Writing GeoJSON to file...\n";
file_put_contents(OUTPUT_FILE, json_encode($geojson, JSON_PRETTY_PRINT));

// Display trip statistics
echo "\nTrip Statistics:\n";
echo str_repeat('-', 80) . "\n";
echo sprintf("%-10s %-15s %-15s %-15s %-15s %-10s\n", 
    "Trip ID", "Distance (km)", "Duration (min)", "Avg Speed (km/h)", "Max Speed (km/h)", "Points");
echo str_repeat('-', 80) . "\n";

foreach ($tripStats as $tripId => $stats) {
    echo sprintf("%-10s %-15s %-15s %-15s %-15s %-10s\n", 
        $tripId, 
        $stats['distance'], 
        $stats['duration'], 
        $stats['avg_speed'], 
        $stats['max_speed'],
        $stats['points']
    );
}

echo "\nProcessing complete!\n";
echo "- Generated " . count($tripFeatures) . " trips\n";
echo "- Output saved to " . OUTPUT_FILE . "\n";
echo "- Rejected points logged to " . REJECTS_LOG . "\n";
?>
