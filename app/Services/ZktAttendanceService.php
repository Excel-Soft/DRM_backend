<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Exception;
use DateTime;

class ZktAttendanceService
{
    public function getGroupedAttendanceData()
    {
        $rows = DB::select("
            SELECT
                u.user_id AS main_user_id,
                u.att_id,
                u.name AS user_name,
                r.user_id AS raw_att_id,
                r.office,
                r.device_ip,
                r.uid,
                DATE(r.att_timestamp) AS att_date,
                MIN(r.att_timestamp) AS check_in,
                MAX(r.att_timestamp) AS check_out
            FROM webxl_raw_attendence r
            INNER JOIN webxl_user u
                ON u.att_id = r.user_id
            WHERE r.att_timestamp IS NOT NULL
              AND YEAR(r.att_timestamp) = YEAR(CURDATE())
            GROUP BY u.user_id, u.att_id, r.user_id, r.office, DATE(r.att_timestamp)
            ORDER BY r.office ASC, u.name ASC, att_date DESC, check_in DESC
        ");

        $autoSetting = DB::table('attendance_auto_settings')->where('id', 1)->first();
        $isAutoEnabled = $autoSetting && (int)$autoSetting->is_enabled === 1;

        $groupedData = [
            'lahore_gulburg' => [],
            'lahore_raya'    => [],
            'sialkot'        => [],
        ];

        foreach ($rows as $r) {
            $officeKey = $this->normalizeOffice($r->office);

            if (!isset($groupedData[$officeKey])) {
                continue;
            }

            $userId   = $r->main_user_id;
            $attId    = $r->att_id;
            $userName = !empty($r->user_name) ? $r->user_name : ('User #' . $userId);

            if (!isset($groupedData[$officeKey][$userId])) {
                $groupedData[$officeKey][$userId] = [
                    'user_id'   => $userId,
                    'att_id'    => $attId,
                    'user_name' => $userName,
                    'records'   => []
                ];
            }

            $groupedData[$officeKey][$userId]['records'][] = [
                'att_date'  => $r->att_date,
                'check_in'  => $r->check_in,
                'check_out' => $r->check_out,
                'office'    => $r->office,
                'device_ip' => $r->device_ip,
                'uid'       => $r->uid,
            ];
        }

        // Convert grouped objects to array so we can index them in JS easily if needed,
        // or just return as is.
        foreach ($groupedData as $office => $users) {
            $groupedData[$office] = array_values($users);
        }

        return [
            'groupedData' => $groupedData,
            'isAutoEnabled' => $isAutoEnabled
        ];
    }

    private function normalizeOffice($office)
    {
        $office = trim((string)$office);
        $officeLower = strtolower($office);

        if (strpos($officeLower, 'lahore gulburg branch') !== false) {
            return 'lahore_gulburg';
        }

        if (strpos($officeLower, 'lahore raya branch') !== false) {
            return 'lahore_raya';
        }

        if (strpos($officeLower, 'sialkot branch') !== false) {
            return 'sialkot';
        }

        return 'other';
    }

    public function toggleAutoSetting($status)
    {
        $status = $status === 1 ? 1 : 0;
        $now = now();

        DB::statement("
            INSERT INTO attendance_auto_settings (id, is_enabled, enabled_at, updated_at)
            VALUES (1, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                is_enabled = VALUES(is_enabled),
                enabled_at = VALUES(enabled_at),
                updated_at = VALUES(updated_at)
        ", [
            $status,
            $status === 1 ? $now : null,
            $now
        ]);

        return $status === 1 ? 'Auto attendance enabled successfully.' : 'Auto attendance disabled successfully.';
    }

    // -- Start Processing Logic --

    public function processAttendance()
    {
        set_time_limit(900);
        ini_set('memory_limit', '2048M');

        list($startDateTime, $endDateTime) = $this->getCurrentYearRange();
        $startDate = date('Y-m-d', strtotime($startDateTime));
        $endDate = date('Y-m-d', strtotime($endDateTime));
        $currentYear = date('Y');
        $today = date('Y-m-d');

        $publicHolidayMap = $this->getPublicHolidayMap($startDate, $endDate);
        $dateRange = $this->getDateRangeArray($startDate, $endDate);

        $usersData = [];
        $attIdToMainUser = [];
        $subUserToMainUser = [];
        $allMainUsers = [];

        $userResult = DB::table('webxl_user')
            ->whereNotNull('att_id')
            ->where('att_id', '!=', '')
            ->get();

        foreach ($userResult as $userData) {
            $attId = trim((string) $userData->att_id);
            if ($attId === '') continue;

            $usersData[$attId] = (array)$userData;
            $allMainUsers[$userData->user_id] = (array)$userData;

            if (!empty($userData->salary_distribution)) {
                $subUsers = explode(',', $userData->salary_distribution);
                foreach ($subUsers as $subUser) {
                    $subUser = trim($subUser);
                    if ($subUser !== '') {
                        $subUserToMainUser[$subUser] = (array)$userData;
                    }
                }
            }
        }

        foreach ($usersData as $attId => $userData) {
            $userId = $userData['user_id'];
            if (isset($subUserToMainUser[$userId])) {
                $attIdToMainUser[$attId] = $subUserToMainUser[$userId];
            } else {
                $attIdToMainUser[$attId] = $userData;
            }
        }

        $existingRecords = [];
        $existingResult = DB::table('webxl_attendance')
            ->where('date', '>=', $startDate)
            ->where('date', '<=', $endDate)
            ->get();

        foreach ($existingResult as $existingRow) {
            $existingRecords[$existingRow->user_id . '_' . $existingRow->date] = (array)$existingRow;
        }

        $rawAttendanceMap = [];
        $rawResult = DB::select("
            SELECT
                r.user_id,
                DATE(r.att_timestamp) AS att_date,
                MIN(TIME(r.att_timestamp)) AS check_in_time,
                MAX(TIME(r.att_timestamp)) AS check_out_time,
                GROUP_CONCAT(TIME(r.att_timestamp) ORDER BY r.att_timestamp ASC SEPARATOR ' ') AS all_punches,
                COUNT(*) AS punch_count
            FROM webxl_raw_attendence r
            WHERE r.att_timestamp IS NOT NULL
              AND r.att_timestamp >= ?
              AND r.att_timestamp <= ?
            GROUP BY r.user_id, DATE(r.att_timestamp)
            ORDER BY DATE(r.att_timestamp) ASC, r.user_id ASC
        ", [$startDate . ' 00:00:00', $endDateTime]);

        $mainUserBatch = [];
        $salaryDistributionBatch = [];
        $missingLeaveBatch = [];
        $holidayBatch = [];

        $allProcessedUserIds = [];
        $monthlyUsers = [];

        $processedRows = 0;
        $updatedExistingRows = 0;
        $notFoundUsers = 0;
        $missingLeaveInserted = 0;
        $sundaySkipped = 0;
        $publicHolidaySkipped = 0;

        foreach ($rawResult as $row) {
            $acNo = trim((string) ($row->user_id ?? ''));
            $date = $row->att_date ?? '';
            $timeIn = $row->check_in_time ?? '';
            $timeOut = $row->check_out_time ?? '';
            $allPunches = trim((string) ($row->all_punches ?? ''));
            $punchCount = (int) ($row->punch_count ?? 0);

            if ($punchCount <= 1 || $timeIn === $timeOut) {
                $timeOut = '';
            }

            $multiesAttes = $allPunches !== '' ? preg_split('/\s+/', $allPunches) : [];

            $mainUserData = null;
            if ($acNo !== '') {
                if (isset($attIdToMainUser[$acNo])) {
                    $mainUserData = $attIdToMainUser[$acNo];
                } elseif (is_numeric($acNo) && isset($attIdToMainUser[(string) (int) $acNo])) {
                    $mainUserData = $attIdToMainUser[(string) (int) $acNo];
                }
            }

            if (!$mainUserData) {
                $notFoundUsers++;
                continue;
            }

            $user_id = $mainUserData['user_id'];
            $userTimeIn = $mainUserData['timeIn'];
            $userTimeOut = $mainUserData['timeOut'];
            $branch = $mainUserData['branch'];
            $salary_distribution = $mainUserData['salary_distribution'];

            $newDate = date('Y-m-d', strtotime($date));

            if (date('Y', strtotime($newDate)) != $currentYear) {
                continue;
            }

            $month = date('m', strtotime($newDate));
            $year = date('Y', strtotime($newDate));
            $monthKey = $year . '-' . $month;

            $absent = 'False';
            $meeting = 'no';
            $isPublicHoliday = isset($publicHolidayMap[$newDate]);

            $timeIn = $this->normalizeTimeValue($timeIn);
            $timeOut = $this->normalizeTimeValue($timeOut);
            $userTimeIn = $this->normalizeTimeValue($userTimeIn);
            $userTimeOut = $this->normalizeTimeValue($userTimeOut);
            $multiesAttes = array_values(array_filter(array_map([$this, 'normalizeTimeValue'], $multiesAttes)));

            $lateInfo = $this->calculateLateMinutes($timeIn, $timeOut, $userTimeIn, $userTimeOut, $multiesAttes, $newDate);

            // Fetch from ClientsInMeetingStarPersonApproved
            $monthlyMeetings = $this->clientsInMeetingStarPersonApproved($user_id, $newDate);
            if (!empty($monthlyMeetings) && isset($monthlyMeetings[0]->per_start_time)) {
                $meetingDate = date('Y-m-d', strtotime($monthlyMeetings[0]->per_start_time));
                if ($meetingDate === $newDate && empty($timeOut) && $newDate !== $today) {
                    $timeOut = '18:00';
                    $meeting = 'yes';
                    $lateInfo = $this->calculateLateMinutes($timeIn, $timeOut, $userTimeIn, $userTimeOut, $multiesAttes, $newDate);
                }
            }

            if ($isPublicHoliday) {
                $lateInfo['late_minutes'] = 0;
                $lateInfo['late_formatted'] = '0:0';
            }

            if ($newDate === $today && !empty($lateInfo['processed_time_in']) && empty($lateInfo['processed_time_out'])) {
                $lateAbsentValue = '0:0';
            } else {
                $lateAbsentValue = ($absent === 'True') ? 'True' : $lateInfo['late_formatted'];
            }

            $recordKey = $user_id . '_' . $newDate;
            $finalTimeIn = $lateInfo['processed_time_in'] ?: $timeIn;
            $finalTimeOut = $lateInfo['processed_time_out'] ?: $timeOut;

            $attendanceRow = $this->prepareAttendanceRow(
                $user_id,
                $finalTimeIn,
                $finalTimeOut,
                $lateAbsentValue,
                $meeting,
                $branch,
                $newDate
            );

            if (!isset($existingRecords[$recordKey])) {
                $mainUserBatch[] = $attendanceRow;
                $existingRecords[$recordKey] = $attendanceRow;
                $processedRows++;
            } else {
                $existingTimeOut = $this->normalizeTimeValue($existingRecords[$recordKey]['timeOut'] ?? '');
                $existingLateAbsent = trim($existingRecords[$recordKey]['late_absent'] ?? '');

                $needsUpdate = false;
                if (empty($existingTimeOut)) {
                    if (!empty($finalTimeOut)) {
                        $needsUpdate = true;
                    } elseif ($newDate !== $today && $existingLateAbsent !== $lateAbsentValue) {
                        $needsUpdate = true;
                    }
                }

                if ($needsUpdate) {
                    $mainUserBatch[] = $attendanceRow;
                    $existingRecords[$recordKey] = array_merge($existingRecords[$recordKey], $attendanceRow);
                    $updatedExistingRows++;
                }
            }

            $rawAttendanceMap[$user_id][$newDate] = true;
            $allProcessedUserIds[] = $user_id;
            $monthlyUsers[$monthKey][] = $user_id;

            if (!empty($salary_distribution)) {
                $sa_dis = explode(',', $salary_distribution);
                foreach ($sa_dis as $sa_dis_user) {
                    $sa_dis_user = trim($sa_dis_user);

                    if ($sa_dis_user === '' || $sa_dis_user == $user_id) {
                        continue;
                    }

                    $salaryRecordKey = $sa_dis_user . '_' . $newDate;
                    $salaryAttendanceRow = $this->prepareAttendanceRow(
                        $sa_dis_user,
                        $finalTimeIn,
                        $finalTimeOut,
                        $lateAbsentValue,
                        $meeting,
                        $branch,
                        $newDate
                    );

                    if (!isset($existingRecords[$salaryRecordKey])) {
                        $salaryDistributionBatch[] = $salaryAttendanceRow;
                        $existingRecords[$salaryRecordKey] = $salaryAttendanceRow;
                    } else {
                        $existingSalaryTimeOut = $this->normalizeTimeValue($existingRecords[$salaryRecordKey]['timeOut'] ?? '');
                        $existingSalaryLateAbsent = trim($existingRecords[$salaryRecordKey]['late_absent'] ?? '');

                        $salaryNeedsUpdate = false;
                        if (empty($existingSalaryTimeOut)) {
                            if (!empty($finalTimeOut)) {
                                $salaryNeedsUpdate = true;
                            } elseif ($newDate !== $today && $existingSalaryLateAbsent !== $lateAbsentValue) {
                                $salaryNeedsUpdate = true;
                            }
                        }

                        if ($salaryNeedsUpdate) {
                            $salaryDistributionBatch[] = $salaryAttendanceRow;
                            $existingRecords[$salaryRecordKey] = array_merge($existingRecords[$salaryRecordKey], $salaryAttendanceRow);
                        }
                    }

                    $rawAttendanceMap[$sa_dis_user][$newDate] = true;
                    $allProcessedUserIds[] = $sa_dis_user;
                    $monthlyUsers[$monthKey][] = $sa_dis_user;
                }
            }
        }

        foreach ($allMainUsers as $mainUserId => $mainUserData) {
            $branch = $mainUserData['branch'] ?? '';
            $salary_distribution = $mainUserData['salary_distribution'] ?? '';

            $relatedUsers = [$mainUserId];
            if (!empty($salary_distribution)) {
                $sa_dis = explode(',', $salary_distribution);
                foreach ($sa_dis as $sa_dis_user) {
                    $sa_dis_user = trim($sa_dis_user);
                    if ($sa_dis_user !== '') {
                        $relatedUsers[] = $sa_dis_user;
                    }
                }
            }

            $relatedUsers = array_unique($relatedUsers);

            foreach ($relatedUsers as $targetUserId) {
                foreach ($dateRange as $checkDate) {
                    if ($checkDate >= $today) {
                        continue;
                    }

                    if (date('Y', strtotime($checkDate)) != $currentYear) {
                        continue;
                    }

                    $recordKey = $targetUserId . '_' . $checkDate;

                    if (isset($publicHolidayMap[$checkDate])) {
                        if (!isset($rawAttendanceMap[$targetUserId][$checkDate])) {
                            $holidayName = $publicHolidayMap[$checkDate]['name'];
                            $targetUserData = $allMainUsers[$targetUserId] ?? $mainUserData;
                            $targetTimeIn = !empty($targetUserData['timeIn']) ? $targetUserData['timeIn'] : '09:00';
                            $targetTimeOut = !empty($targetUserData['timeOut']) ? $targetUserData['timeOut'] : '18:00';

                            $holidayBatch[] = $this->prepareAttendanceRow(
                                $targetUserId,
                                $targetTimeIn,
                                $targetTimeOut,
                                $holidayName,
                                'no',
                                $branch,
                                $checkDate
                            );

                            $allProcessedUserIds[] = $targetUserId;
                            $month = date('m', strtotime($checkDate));
                            $year = date('Y', strtotime($checkDate));
                            $monthKey = $year . '-' . $month;
                            $monthlyUsers[$monthKey][] = $targetUserId;
                            $publicHolidaySkipped++;
                        }
                        continue;
                    }

                    if (isset($existingRecords[$recordKey])) {
                        continue;
                    }

                    if ($this->isSunday($checkDate)) {
                        $sundaySkipped++;
                        continue;
                    }

                    $missingLeaveBatch[] = $this->prepareAttendanceRow(
                        $targetUserId,
                        null,
                        null,
                        'True',
                        'no',
                        $branch,
                        $checkDate
                    );
                    $existingRecords[$recordKey] = true;
                    $missingLeaveInserted++;

                    $allProcessedUserIds[] = $targetUserId;
                    $month = date('m', strtotime($checkDate));
                    $year = date('Y', strtotime($checkDate));
                    $monthKey = $year . '-' . $month;
                    $monthlyUsers[$monthKey][] = $targetUserId;
                }
            }
        }

        $allProcessedUserIds = array_unique($allProcessedUserIds);

        DB::beginTransaction();
        try {
            if (!empty($mainUserBatch)) {
                $this->insertAttendanceBatch($mainUserBatch, 'regular');
            }
            if (!empty($salaryDistributionBatch)) {
                $this->insertAttendanceBatch($salaryDistributionBatch, 'salary_distribution');
            }
            if (!empty($holidayBatch)) {
                $this->insertHolidayAttendanceBatch($holidayBatch);
            }
            if (!empty($missingLeaveBatch)) {
                $this->insertAttendanceBatch($missingLeaveBatch, 'missing_leave');
            }

            $monthlyProcessed = 0;
            foreach ($monthlyUsers as $monthKey => $userIds) {
                list($year, $month) = explode('-', $monthKey);
                $uniqueUserIds = array_unique($userIds);
                $res = $this->processMonthlyRecords($uniqueUserIds, $month, $year, 'mixed');
                $monthlyProcessed += $res['updated'];
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Attendance Processed successfully',
                'data' => [
                    'range' => ['start' => $startDate, 'end' => $endDate],
                    'public_holidays_loaded' => count($publicHolidayMap),
                    'insertion_results' => [
                        'main_users' => count($mainUserBatch),
                        'salary_distribution' => count($salaryDistributionBatch),
                        'missing_leave_records' => count($missingLeaveBatch),
                        'monthly_processed' => $monthlyProcessed,
                    ],
                    'sunday_skipped' => $sundaySkipped,
                    'public_holiday_skipped' => $publicHolidaySkipped,
                    'skipped_existing' => 0,
                    'not_found_att_ids' => $notFoundUsers
                ]
            ];
        } catch (Exception $e) {
            DB::rollBack();
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function getCurrentYearRange()
    {
        $currentYear = date('Y');
        $start = $currentYear . '-01-01';
        $end = date('Y-m-d 23:59:59');
        return [$start, $end];
    }

    private function getPublicHolidayMap($startDate, $endDate)
    {
        $holidayMap = [];
        $results = DB::table('webxl_attribute')
            ->select('name', 'time')
            ->where('refId', '11')
            ->whereNotNull('time')
            ->whereDate('time', '>=', $startDate)
            ->whereDate('time', '<=', $endDate)
            ->get();

        foreach ($results as $row) {
            $holidayDate = date('Y-m-d', strtotime($row->time));
            $holidayMap[$holidayDate] = [
                'name' => $row->name ?? '',
                'time' => $row->time ?? ''
            ];
        }

        return $holidayMap;
    }

    private function getDateRangeArray($startDate, $endDate)
    {
        $dates = [];
        $current = strtotime($startDate);
        $end = strtotime($endDate);

        while ($current <= $end) {
            $dates[] = date('Y-m-d', $current);
            $current = strtotime('+1 day', $current);
        }

        return $dates;
    }

    private function isSunday($date)
    {
        return date('N', strtotime($date)) == 7;
    }

    private function isTodayDate($date)
    {
        return $date === date('Y-m-d');
    }

    private function formatLateMinutesToHoursMinutes($totalMinutes)
    {
        $totalMinutes = (int) floor($totalMinutes);
        if ($totalMinutes < 0) {
            $totalMinutes = 0;
        }

        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        return $hours . ':' . $minutes;
    }

    private function normalizeTimeValue($time)
    {
        $time = trim((string) $time);

        if ($time === '' || $time === '00:00:00' || $time === '00:00') {
            return '';
        }

        if (preg_match('/\d{4}-\d{2}-\d{2}\s+(\d{1,2}:\d{2}(?::\d{2})?)/', $time, $m)) {
            $time = $m[1];
        }

        if (preg_match('/^0(\d{2}:\d{2}(?::\d{2})?)$/', $time, $m)) {
            $time = $m[1];
        }

        if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', $time, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                return sprintf('%02d:%02d', $h, $i);
            }
            return '';
        }

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                return sprintf('%02d:%02d', $h, $i);
            }
            return '';
        }

        return '';
    }

    private function calculateLateMinutes($timeIn, $timeOut, $userTimeIn, $userTimeOut, $multiesAttes = [], $attendanceDate = '')
    {
        $lateMinutes = 0;

        $timeIn = $this->normalizeTimeValue($timeIn);
        $timeOut = $this->normalizeTimeValue($timeOut);
        $userTimeIn = $this->normalizeTimeValue($userTimeIn);
        $userTimeOut = $this->normalizeTimeValue($userTimeOut);

        $multiesAttes = array_values(array_filter(array_map([$this, 'normalizeTimeValue'], $multiesAttes)));

        $first = !empty($multiesAttes) ? $multiesAttes[0] : '';
        $last = !empty($multiesAttes) ? $multiesAttes[count($multiesAttes) - 1] : '';
        $isCurrentDate = !empty($attendanceDate) && $this->isTodayDate($attendanceDate);

        if (!empty($timeIn) && !empty($userTimeIn) && strtotime($timeIn) > strtotime($userTimeIn)) {
            $startDate = new DateTime($userTimeIn);
            $sinceStart = $startDate->diff(new DateTime($timeIn));
            $lateMinutes += ($sinceStart->h * 60) + $sinceStart->i;
        }

        if (!empty($timeOut) && !empty($userTimeOut) && strtotime($timeOut) < strtotime($userTimeOut)) {
            $endDate = new DateTime($timeOut);
            $sinceEnd = $endDate->diff(new DateTime($userTimeOut));
            $lateMinutes += ($sinceEnd->h * 60) + $sinceEnd->i;
        }

        if (empty($timeOut) && !empty($timeIn)) {
            if (count($multiesAttes) > 1 && !empty($last) && $last !== $timeIn) {
                $timeOut = $last;
                if (!empty($userTimeOut) && strtotime($last) < strtotime($userTimeOut)) {
                    $endDate = new DateTime($last);
                    $sinceEnd = $endDate->diff(new DateTime($userTimeOut));
                    $lateMinutes += ($sinceEnd->h * 60) + $sinceEnd->i;
                }
            } else {
                if ($isCurrentDate) {
                    $timeOut = '';
                } else {
                    $lateMinutes = 8 * 60;
                }
            }
        }

        if (empty($timeIn) && !empty($timeOut)) {
            if (count($multiesAttes) > 1 && !empty($first) && $first !== $timeOut) {
                $timeIn = $first;
                if (!empty($userTimeIn) && strtotime($first) > strtotime($userTimeIn)) {
                    $startDate = new DateTime($userTimeIn);
                    $sinceStart = $startDate->diff(new DateTime($first));
                    $lateMinutes += ($sinceStart->h * 60) + $sinceStart->i;
                }
            } else {
                if ($isCurrentDate) {
                    $timeIn = '';
                    $timeOut = '';
                    $lateMinutes = 0;
                } else {
                    $lateMinutes = 8 * 60;
                }
            }
        }

        return [
            'late_minutes' => $lateMinutes,
            'late_formatted' => $this->formatLateMinutesToHoursMinutes($lateMinutes),
            'processed_time_in' => $timeIn,
            'processed_time_out' => $timeOut
        ];
    }

    private function clientsInMeetingStarPersonApproved($user_id, $newDate)
    {
        return DB::select("
            SELECT id, com_id, user_id, status, service, start_time, end_time, note, create_at, manager, status, manager_approve, per_start_time, per_status
            FROM webxl_visit_meeting
            WHERE user_id = ?
              AND manager = 'Approved'
              AND (per_status = 0 OR per_status = 1)
              AND DATE(create_at) = ?
        ", [$user_id, $newDate]);
    }

    private function prepareAttendanceRow($userId, $timeIn, $timeOut, $lateAbsent, $meeting, $branch, $date)
    {
        return [
            'user_id' => $userId,
            'timeIn' => (!empty($timeIn) ? $timeIn : null),
            'timeOut' => (!empty($timeOut) ? $timeOut : null),
            'late_absent' => $lateAbsent,
            'meeting' => $meeting,
            'branch' => $branch,
            'date' => $date
        ];
    }

    private function insertAttendanceBatch($batchRows, $batchType = 'regular')
    {
        if (empty($batchRows)) {
            return true;
        }
        foreach (array_chunk($batchRows, 500) as $chunk) {
            DB::table('webxl_attendance')->upsert(
                $chunk,
                ['user_id', 'date'],
                ['timeIn', 'timeOut', 'late_absent', 'meeting', 'branch']
            );
        }
        return true;
    }

    private function insertHolidayAttendanceBatch($batchRows)
    {
        if (empty($batchRows)) {
            return true;
        }
        foreach (array_chunk($batchRows, 500) as $chunk) {
            DB::table('webxl_attendance')->upsert(
                $chunk,
                ['user_id', 'date'],
                ['timeIn', 'timeOut', 'late_absent', 'meeting', 'branch']
            );
        }
        return true;
    }

    private function processMonthlyRecords($userIds, $month, $year, $userType = 'regular')
    {
        $updatedUsers = 0;
        $errors = 0;

        foreach ($userIds as $user_id) {
            try {
                $monthlyQuery = "SELECT
                    wa.user_id,
                    MONTH(wa.date) as month,
                    YEAR(wa.date) as year,
                    SUM(CASE WHEN wa.late_absent = 'True' THEN 1 ELSE 0 END) as total_leaves,
                    COUNT(*) as total_days,
                    SUM(
                        CASE
                            WHEN wa.late_absent != 'True' AND wa.late_absent != '0:0' THEN
                                CAST(SUBSTRING_INDEX(wa.late_absent, ':', 1) AS UNSIGNED) * 60 +
                                CAST(SUBSTRING_INDEX(wa.late_absent, ':', -1) AS UNSIGNED)
                            ELSE 0
                        END
                    ) as total_late_minutes,
                    u.branch
                FROM webxl_attendance wa
                LEFT JOIN webxl_user u ON wa.user_id = u.user_id
                WHERE wa.user_id = ?
                  AND MONTH(wa.date) = ?
                  AND YEAR(wa.date) = ?
                GROUP BY wa.user_id, MONTH(wa.date), YEAR(wa.date)";

                $monthlyResult = DB::select($monthlyQuery, [$user_id, $month, $year]);

                if (!empty($monthlyResult)) {
                    $monthData = $monthlyResult[0];

                    $leaves = $monthData->total_leaves;
                    $branch = $monthData->branch ?? '';
                    $totalLateMinutes = (int) ($monthData->total_late_minutes ?? 0);

                    $lateHours = floor($totalLateMinutes / 60);
                    $lateMinutes = $totalLateMinutes % 60;

                    $record = [
                        'user_id' => $user_id,
                        'leaves' => $leaves,
                        'lateHour' => $lateHours,
                        'lateMin' => $lateMinutes,
                        'branch' => $branch,
                        'month' => $month,
                        'year' => $year
                    ];

                    DB::table('webxl_attendance_month')->upsert(
                        [$record],
                        ['user_id', 'month', 'year'],
                        ['leaves', 'lateHour', 'lateMin', 'branch']
                    );

                    $updatedUsers++;

                    DB::table('webxl_attendance_month_history')->upsert(
                        [$record],
                        ['user_id', 'month', 'year'],
                        ['leaves', 'lateHour', 'lateMin', 'branch']
                    );
                } else {
                    $errors++;
                }
            } catch (Exception $e) {
                $errors++;
                error_log('Error processing monthly data for ' . $userType . ' user ' . $user_id . ': ' . $e->getMessage());
            }
        }

        return ['updated' => $updatedUsers, 'errors' => $errors];
    }
}
