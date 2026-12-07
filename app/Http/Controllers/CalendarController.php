<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalendarMonthRequest;
use App\Models\Content;
use App\Services\TimezoneService;
use Carbon\Carbon;

class CalendarController extends Controller
{
    /**
     * Menampilkan month view calendar untuk shared Admin workspace (SIMKONTEN v2).
     */
    public function index(CalendarMonthRequest $request)
    {
        $validated = $request->validated();
        $todayWita = now()->setTimezone(TimezoneService::TIMEZONE_WITA);

        $month = Carbon::create(
            $validated['year'] ?? $todayWita->year,
            $validated['month'] ?? $todayWita->month,
            1,
            0,
            0,
            0,
            TimezoneService::TIMEZONE_WITA,
        )->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();

        // Database menyimpan UTC; batas bulan dihitung di WITA lalu dikonversi.
        $rangeStart = $month->copy()->utc();
        $rangeEnd = $monthEnd->copy()->utc();

        $query = Content::query()
            ->select(['id', 'content_type_id', 'created_by', 'title', 'status', 'scheduled_at'])
            ->with([
                'contentType:id,name',
                'creator:id,name',
            ])
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$rangeStart, $rangeEnd])
            ->orderBy('scheduled_at');

        $eventsByDate = $query->get()->groupBy(
            fn (Content $content) => TimezoneService::toWita($content->scheduled_at)?->toDateString(),
        );

        $calendarDays = [];
        $day = $month->copy()->startOfWeek();
        $gridEnd = $monthEnd->copy()->endOfWeek();
        while ($day->lte($gridEnd)) {
            $calendarDays[] = $day->copy();
            $day->addDay();
        }

        return view('calendar.index', [
            'month' => $month,
            'calendarDays' => $calendarDays,
            'eventsByDate' => $eventsByDate,
            'isAdmin' => true,
            'routeName' => 'admin.calendar',
        ]);
    }
}
