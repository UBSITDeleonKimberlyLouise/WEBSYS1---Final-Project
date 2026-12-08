<?php

const SCHEDULE_DAYS = ['M' => 'Mon', 'T' => 'Tue', 'W' => 'Wed', 'Th' => 'Thu', 'F' => 'Fri', 'Sa' => 'Sat'];

function scheduleDayList(?string $value): array
{
    preg_match_all('/Th|Sa|M|T|W|F/', (string)$value, $m);

    return array_values(array_intersect(array_keys(SCHEDULE_DAYS), array_unique($m[0])));
}

function scheduleTimesOverlap(array $a, array $b): bool
{
    return $a['start'] !== '' && $a['end'] !== '' && $b['start'] !== '' && $b['end'] !== ''
        && array_intersect($a['days'], $b['days'])
        && $a['start'] < $b['end'] && $b['start'] < $a['end'];
}

function scheduleTimeLabel(string $start, string $end): string
{
    return date('g:i A', strtotime($start)) . ' – ' . date('g:i A', strtotime($end));
}

function classTimeSlots(PDO $pdo): array
{
    $slots = [];
    foreach ($pdo->query('SELECT slot_id, start_time, end_time FROM class_time_slots ORDER BY start_time')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $start = substr($row['start_time'], 0, 5);
        $end = substr($row['end_time'], 0, 5);
        $slots[(int)$row['slot_id']] = ['id' => (int)$row['slot_id'], 'start' => $start, 'end' => $end, 'label' => scheduleTimeLabel($start, $end)];
    }

    return $slots;
}

function sectionClassRows(PDO $pdo, int $sectionId): array
{
    $q = $pdo->prepare(
        "SELECT ss.section_subject_id, ss.subject_id, ss.teacher_id, ss.schedule_days, ss.start_time, ss.end_time, ss.room,
                s.subject_code, s.subject_name,
                EXISTS (SELECT 1 FROM subject_elective_clusters sec WHERE sec.subject_id = ss.subject_id) AS is_elective,
                (EXISTS (SELECT 1 FROM grades g WHERE g.section_subject_id = ss.section_subject_id)
                 OR EXISTS (SELECT 1 FROM student_electives se WHERE se.section_subject_id = ss.section_subject_id)
                 OR EXISTS (SELECT 1 FROM grade_period_locks l WHERE l.section_subject_id = ss.section_subject_id)) AS in_use
         FROM section_subjects ss
         JOIN subjects s ON s.subject_id = ss.subject_id
         WHERE ss.section_id = ?
         ORDER BY ss.start_time IS NULL, ss.start_time, s.subject_name"
    );
    $q->execute([$sectionId]);

    $rows = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[(int)$r['section_subject_id']] = [
            'id'       => (int)$r['section_subject_id'],
            'subject'  => (int)$r['subject_id'],
            'code'     => $r['subject_code'],
            'label'    => $r['subject_name'],
            'teacher'  => $r['teacher_id'] ? (int)$r['teacher_id'] : null,
            'days'     => scheduleDayList($r['schedule_days']),
            'start'    => $r['start_time'] ? substr($r['start_time'], 0, 5) : '',
            'end'      => $r['end_time'] ? substr($r['end_time'], 0, 5) : '',
            'room'     => (string)($r['room'] ?? ''),
            'elective' => (bool)$r['is_elective'],
            'in_use'   => (bool)$r['in_use'],
        ];
    }

    return $rows;
}

function teacherBusyTimes(PDO $pdo, int $sectionId): array
{
    $q = $pdo->prepare(
        "SELECT ss.teacher_id, ss.schedule_days, ss.start_time, ss.end_time, s.subject_name, cs.grade_level, cs.section_name
         FROM section_subjects ss
         JOIN class_sections cs ON cs.section_id = ss.section_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         JOIN subjects s ON s.subject_id = ss.subject_id
         WHERE sy.year_status = 'Current' AND ss.section_id <> ? AND ss.teacher_id IS NOT NULL
           AND ss.start_time IS NOT NULL AND ss.end_time IS NOT NULL"
    );
    $q->execute([$sectionId]);

    $busy = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $busy[(int)$r['teacher_id']][] = [
            'days'  => scheduleDayList($r['schedule_days']),
            'start' => substr($r['start_time'], 0, 5),
            'end'   => substr($r['end_time'], 0, 5),
            'label' => $r['subject_name'] . ', ' . $r['grade_level'] . ' ' . $r['section_name'],
        ];
    }

    return $busy;
}

function qualifiedTeachers(PDO $pdo, array $subjectIds): array
{
    if (!$subjectIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($subjectIds), '?'));
    $q = $pdo->prepare(
        "SELECT ts.subject_id, t.teacher_id, CONCAT(t.last_name, ', ', t.first_name) AS name
         FROM teacher_subjects ts
         JOIN teachers t ON t.teacher_id = ts.teacher_id
         JOIN users u ON u.user_id = t.user_id
         WHERE ts.subject_id IN ($placeholders) AND t.employment_status = 'Active' AND u.account_status = 'Active'
           AND u.role IN ('Subject Teacher', 'Teacher Adviser')
         ORDER BY t.last_name, t.first_name"
    );
    $q->execute(array_values($subjectIds));

    $teachers = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $teachers[(int)$r['subject_id']][(int)$r['teacher_id']] = $r['name'];
    }

    return $teachers;
}

function sectionTimeConflict(array $row, array $rows): ?string
{
    foreach ($rows as $other) {
        if ($other['id'] === $row['id'] || ($row['elective'] && $other['elective'])) {
            continue;
        }
        if (scheduleTimesOverlap($row, $other)) {
            return $other['label'] . ' is already scheduled at that time.';
        }
    }

    return null;
}

function teacherTimeConflict(array $row, array $rows, array $busy): ?string
{
    if (!$row['teacher']) {
        return null;
    }
    foreach ($rows as $other) {
        if ($other['id'] !== $row['id'] && $other['teacher'] === $row['teacher'] && scheduleTimesOverlap($row, $other)) {
            return 'The teacher already handles ' . $other['label'] . ' in your section at that time.';
        }
    }
    foreach ($busy[$row['teacher']] ?? [] as $class) {
        if (scheduleTimesOverlap($row, $class)) {
            return 'The teacher already has ' . $class['label'] . ' at that time.';
        }
    }

    return null;
}
