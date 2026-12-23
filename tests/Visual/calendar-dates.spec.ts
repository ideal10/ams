import { expect, test } from "@playwright/test";
import { addDays, addMonths, caretAfterDigits, clamp, fromDayFirst, isWithin, maskDayFirst, monthWeeks, parseIso, toDayFirst, weekday } from "../../resources/js/shared/dates/calendar";

/**
 * The days behind the date field (shared/components/date-picker). They need no
 * page: `npx playwright test calendar-dates --no-deps --project=desktop`.
 */
test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== "desktop", "The same in every viewport.");
});

test("a day is read and written day first", () => {
    expect(toDayFirst("2026-12-03")).toBe("03/12/2026");
    expect(fromDayFirst("03/12/2026")).toBe("2026-12-03");
    expect(toDayFirst(null)).toBe("");
});

test("what is not a day of the calendar is no date", () => {
    for (const value of ["2026-02-29", "2026-13-01", "2026-04-31", "0026-01-01", "2026-1-1", ""]) {
        expect(parseIso(value)).toBeNull();
    }
    expect(parseIso("2028-02-29")).toEqual({ year: 2028, month: 2, day: 29 });
    expect(fromDayFirst("31/02/2026")).toBe("");
    expect(fromDayFirst("03/12/20")).toBe("");
});

test("the slashes are put in while typing", () => {
    expect(["0", "03", "031", "0312", "03122", "03122026", "031220269"].map(maskDayFirst)).toEqual(["0", "03", "03/1", "03/12", "03/12/2", "03/12/2026", "03/12/2026"]);
    expect(maskDayFirst("3/")).toBe("03");
    expect(maskDayFirst("3/1/2026")).toBe("03/01/2026");
    expect(maskDayFirst("2026-12-03")).toBe("03/12/2026");
    expect(maskDayFirst("ab")).toBe("");
});

test("the caret stays after the same digit", () => {
    expect(caretAfterDigits("03/12/2026", 0)).toBe(0);
    expect(caretAfterDigits("03/12/2026", 2)).toBe(2);
    expect(caretAfterDigits("03/12/2026", 3)).toBe(4);
});

test("moving by months keeps the day or takes the last one", () => {
    expect(addMonths("2026-01-31", 1)).toBe("2026-02-28");
    expect(addMonths("2026-12-15", 1)).toBe("2027-01-15");
    expect(addMonths("2026-01-15", -1)).toBe("2025-12-15");
    expect(addMonths("2028-02-29", -12)).toBe("2027-02-28");
    expect(addDays("2026-12-31", 1)).toBe("2027-01-01");
});

test("the weeks start on Monday", () => {
    expect(weekday("2026-12-21")).toBe(0);
    expect(weekday("2026-12-27")).toBe(6);

    const weeks = monthWeeks(2026, 12);
    expect(weeks[0]).toEqual([null, "2026-12-01", "2026-12-02", "2026-12-03", "2026-12-04", "2026-12-05", "2026-12-06"]);
    expect(weeks.every((week) => week.length === 7)).toBe(true);
    expect(weeks.flat().filter(Boolean)).toHaveLength(31);
});

test("the limits are allowed days", () => {
    expect(isWithin("2026-12-10", "2026-12-10", "2026-12-10")).toBe(true);
    expect(isWithin("2026-12-11", undefined, "2026-12-10")).toBe(false);
    expect(clamp("2026-12-20", "2026-12-01", "2026-12-10")).toBe("2026-12-10");
    expect(clamp("2026-11-20", "2026-12-01")).toBe("2026-12-01");
});
