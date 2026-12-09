-- December 2026 and January 2027 seed data: Buses, Drivers, Routes, and Trips
-- Resource rows and trip schedules are safe to run repeatedly.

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

-- 4. Upcoming trips from December 10, 2026 through January 2027
INSERT INTO trips (bus_id, driver_id, route_id, departure_time, arrival_time, fare, status)
SELECT b.bus_id, d.driver_id, r.route_id, schedule.departure_time, schedule.arrival_time, schedule.fare, 'SCHEDULED'
FROM (
    SELECT 'DEC-101' AS bus_number, 'N01-26-44101' AS license_number, 'Pagadian City' AS origin, 'Cagayan de Oro' AS destination, '2026-12-10 06:00:00' AS departure_time, '2026-12-10 11:00:00' AS arrival_time, 480.00 AS fare
    UNION ALL SELECT 'DEC-102', 'N01-26-44102', 'Zamboanga City', 'Dipolog City', '2026-12-12 08:30:00', '2026-12-12 15:30:00', 650.00
    UNION ALL SELECT 'DEC-103', 'N01-26-44103', 'Ipil', 'Ozamiz City', '2026-12-14 07:00:00', '2026-12-14 11:30:00', 420.00
    UNION ALL SELECT 'DEC-104', 'N01-26-44104', 'Davao City', 'General Santos', '2026-12-16 09:00:00', '2026-12-16 12:30:00', 360.00
    UNION ALL SELECT 'DEC-101', 'N01-26-44101', 'Pagadian City', 'Cagayan de Oro', '2026-12-18 13:00:00', '2026-12-18 18:00:00', 480.00
    UNION ALL SELECT 'DEC-103', 'N01-26-44102', 'Zamboanga City', 'Dipolog City', '2026-12-20 20:00:00', '2026-12-21 03:00:00', 720.00
    UNION ALL SELECT 'DEC-102', 'N01-26-44103', 'Ipil', 'Ozamiz City', '2026-12-22 06:30:00', '2026-12-22 11:00:00', 420.00
    UNION ALL SELECT 'DEC-104', 'N01-26-44104', 'Davao City', 'General Santos', '2026-12-24 14:00:00', '2026-12-24 17:30:00', 360.00
    UNION ALL SELECT 'DEC-101', 'N01-26-44101', 'Pagadian City', 'Cagayan de Oro', '2026-12-26 07:30:00', '2026-12-26 12:30:00', 480.00
    UNION ALL SELECT 'DEC-102', 'N01-26-44102', 'Zamboanga City', 'Dipolog City', '2026-12-28 09:00:00', '2026-12-28 16:00:00', 650.00
    UNION ALL SELECT 'DEC-103', 'N01-26-44103', 'Ipil', 'Ozamiz City', '2026-12-30 08:00:00', '2026-12-30 12:30:00', 420.00
    UNION ALL SELECT 'DEC-104', 'N01-26-44104', 'Davao City', 'General Santos', '2027-01-02 09:00:00', '2027-01-02 12:30:00', 360.00
    UNION ALL SELECT 'DEC-101', 'N01-26-44101', 'Pagadian City', 'Cagayan de Oro', '2027-01-05 06:00:00', '2027-01-05 11:00:00', 480.00
    UNION ALL SELECT 'DEC-102', 'N01-26-44102', 'Zamboanga City', 'Dipolog City', '2027-01-08 08:30:00', '2027-01-08 15:30:00', 650.00
    UNION ALL SELECT 'DEC-103', 'N01-26-44103', 'Ipil', 'Ozamiz City', '2027-01-11 07:00:00', '2027-01-11 11:30:00', 420.00
    UNION ALL SELECT 'DEC-104', 'N01-26-44104', 'Davao City', 'General Santos', '2027-01-14 09:00:00', '2027-01-14 12:30:00', 360.00
    UNION ALL SELECT 'DEC-101', 'N01-26-44101', 'Pagadian City', 'Cagayan de Oro', '2027-01-17 13:00:00', '2027-01-17 18:00:00', 480.00
    UNION ALL SELECT 'DEC-103', 'N01-26-44102', 'Zamboanga City', 'Dipolog City', '2027-01-20 20:00:00', '2027-01-21 03:00:00', 720.00
    UNION ALL SELECT 'DEC-102', 'N01-26-44103', 'Ipil', 'Ozamiz City', '2027-01-23 06:30:00', '2027-01-23 11:00:00', 420.00
    UNION ALL SELECT 'DEC-104', 'N01-26-44104', 'Davao City', 'General Santos', '2027-01-26 14:00:00', '2027-01-26 17:30:00', 360.00
    UNION ALL SELECT 'DEC-101', 'N01-26-44101', 'Pagadian City', 'Cagayan de Oro', '2027-01-29 07:30:00', '2027-01-29 12:30:00', 480.00
) AS schedule
JOIN buses b ON b.bus_number = schedule.bus_number
JOIN drivers d ON d.license_number = schedule.license_number
JOIN routes r ON r.origin = schedule.origin AND r.destination = schedule.destination
WHERE NOT EXISTS (
    SELECT 1 FROM trips t
    WHERE t.bus_id = b.bus_id
      AND t.driver_id = d.driver_id
      AND t.route_id = r.route_id
      AND t.departure_time = schedule.departure_time
);
