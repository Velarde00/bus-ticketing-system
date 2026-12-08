-- December 2026 Seed Data: Buses, Drivers, Routes, and Trips
-- Safe to run multiple times (uses INSERT IGNORE for unique keys)

-- 1. New Buses
INSERT IGNORE INTO buses (bus_number, bus_type, total_seats, status) VALUES
('DEC-101', 'Air-Conditioned', 40, 'ACTIVE'),
('DEC-102', 'Deluxe', 36, 'ACTIVE'),
('DEC-103', 'Sleeper', 28, 'ACTIVE'),
('DEC-104', 'Air-Conditioned', 44, 'ACTIVE');

-- 2. New Drivers
INSERT IGNORE INTO drivers (first_name, last_name, license_number, phone_number, license_expiry, status) VALUES
('Marco', 'Villanueva', 'N01-26-44101', '09171234501', '2028-11-30', 'ACTIVE'),
('Elena', 'Magtanggol', 'N01-26-44102', '09181234502', '2029-03-15', 'ACTIVE'),
('Ramon', 'Bautista',   'N01-26-44103', '09191234503', '2028-08-20', 'ACTIVE'),
('Carlo', 'Mendoza',    'N01-26-44104', '09201234504', '2029-01-10', 'ACTIVE');

-- 3. New Routes
INSERT INTO routes (origin, destination, distance_km, status)
SELECT 'Pagadian City', 'Cagayan de Oro', 210.00, 'ACTIVE'
WHERE NOT EXISTS (SELECT 1 FROM routes WHERE origin = 'Pagadian City' AND destination = 'Cagayan de Oro');

INSERT INTO routes (origin, destination, distance_km, status)
SELECT 'Zamboanga City', 'Dipolog City', 295.00, 'ACTIVE'
WHERE NOT EXISTS (SELECT 1 FROM routes WHERE origin = 'Zamboanga City' AND destination = 'Dipolog City');

INSERT INTO routes (origin, destination, distance_km, status)
SELECT 'Ipil', 'Ozamiz City', 185.00, 'ACTIVE'
WHERE NOT EXISTS (SELECT 1 FROM routes WHERE origin = 'Ipil' AND destination = 'Ozamiz City');

INSERT INTO routes (origin, destination, distance_km, status)
SELECT 'Davao City', 'General Santos', 150.00, 'ACTIVE'
WHERE NOT EXISTS (SELECT 1 FROM routes WHERE origin = 'Davao City' AND destination = 'General Santos');

-- 4. New December 2026 Trips
INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-02 06:00:00', '2026-12-02 11:00:00', 480.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-101' AND d.license_number = 'N01-26-44101' AND r.origin = 'Pagadian City' AND r.destination = 'Cagayan de Oro';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-04 08:30:00', '2026-12-04 15:30:00', 650.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-102' AND d.license_number = 'N01-26-44102' AND r.origin = 'Zamboanga City' AND r.destination = 'Dipolog City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-06 07:00:00', '2026-12-06 11:30:00', 420.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-103' AND d.license_number = 'N01-26-44103' AND r.origin = 'Ipil' AND r.destination = 'Ozamiz City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-08 09:00:00', '2026-12-08 12:30:00', 360.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-104' AND d.license_number = 'N01-26-44104' AND r.origin = 'Davao City' AND r.destination = 'General Santos';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-10 13:00:00', '2026-12-10 18:00:00', 480.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-101' AND d.license_number = 'N01-26-44101' AND r.origin = 'Pagadian City' AND r.destination = 'Cagayan de Oro';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-12 20:00:00', '2026-12-13 03:00:00', 720.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-103' AND d.license_number = 'N01-26-44102' AND r.origin = 'Zamboanga City' AND r.destination = 'Dipolog City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-15 06:30:00', '2026-12-15 11:00:00', 420.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-102' AND d.license_number = 'N01-26-44103' AND r.origin = 'Ipil' AND r.destination = 'Ozamiz City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-18 14:00:00', '2026-12-18 17:30:00', 360.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-104' AND d.license_number = 'N01-26-44104' AND r.origin = 'Davao City' AND r.destination = 'General Santos';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-20 07:30:00', '2026-12-20 12:30:00', 480.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-101' AND d.license_number = 'N01-26-44101' AND r.origin = 'Pagadian City' AND r.destination = 'Cagayan de Oro';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-22 09:00:00', '2026-12-22 16:00:00', 650.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-102' AND d.license_number = 'N01-26-44102' AND r.origin = 'Zamboanga City' AND r.destination = 'Dipolog City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-24 08:00:00', '2026-12-24 12:30:00', 420.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-103' AND d.license_number = 'N01-26-44103' AND r.origin = 'Ipil' AND r.destination = 'Ozamiz City';

INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, '2026-12-28 10:00:00', '2026-12-28 13:30:00', 360.00, 'SCHEDULED'
FROM buses b, drivers d, routes r
WHERE b.bus_number = 'DEC-104' AND d.license_number = 'N01-26-44104' AND r.origin = 'Davao City' AND r.destination = 'General Santos';
