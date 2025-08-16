## Overview

This script processes GPS tracking data from a CSV file, cleans invalid points, orders them by timestamp, and splits them into separate trips based on time gaps and distance jumps. It then calculates statistics for each trip and outputs a GeoJSON file for visualization.

## Features

- **Data Cleaning**: Validates coordinates and timestamps, logging invalid entries
- **Trip Detection**: Identifies separate trips based on time gaps and distance jumps
- **Trip Statistics**: Calculates distance, duration, average speed, and maximum speed for each trip
- **GeoJSON Output**: Generates a properly formatted GeoJSON file with each trip as a LineString feature
- **Performance**: Optimized to handle large datasets efficiently

## Requirements

- PHP 8.0 or higher


## Files

- `points.csv`: Input CSV file with GPS tracking data
- `process_trips.php`: Main processing script
- `trips.geojson`: Output file with processed trips in GeoJSON format
- `rejects.log`: Log file with records of invalid data points

## Usage

1. Place your GPS data in a CSV file named `points.csv` with the following columns:
   - `device_id`: Identifier for the tracking device
   - `lat`: Latitude (decimal degrees)
   - `lon`: Longitude (decimal degrees)
   - `timestamp`: ISO 8601 formatted timestamp (YYYY-MM-DDTHH:MM:SS)

2. Run the script:
   ```
   php process_trips.php
   ```

3. View the results:
   - `trips.geojson`: Contains the processed trips that can be visualized in any GeoJSON viewer
   - `rejects.log`: Review this file to see which data points were rejected and why

## Trip Detection Logic

The script creates new trips when:
- Time gap between consecutive points is greater than 25 minutes
- Straight-line distance jump between consecutive points is greater than 2 km (using the haversine formula)

## Trip Statistics

For each identified trip, the script calculates:
- **Distance**: Total distance traveled in kilometers
- **Duration**: Total time taken in minutes
- **Average Speed**: Average speed throughout the trip in km/h
- **Maximum Speed**: Maximum speed reached during the trip in km/h

## GeoJSON Output

The output file is a GeoJSON FeatureCollection with each trip represented as a LineString feature. Each feature includes:
- Full coordinate path
- Trip statistics in the properties section
- Unique color for visualization