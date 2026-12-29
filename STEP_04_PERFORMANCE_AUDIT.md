# STEP 04 — PERFORMANCE AUDIT

## Poll Batch-Loading Benchmark (`DiscussionService::listDiscussions()`)
Measured via `CountingPDO` (`scratch/measure_poll_queries.php`):
- `SIZE=1 COUNT=1 QUERIES=4 TIME_MS=0.856`
- `SIZE=5 COUNT=5 QUERIES=4 TIME_MS=0.575`
- `SIZE=10 COUNT=10 QUERIES=4 TIME_MS=0.693`
- `SIZE=20 COUNT=20 QUERIES=4 TIME_MS=1.071`

**Result:** Constant `O(1)` query count (`4` queries regardless of `1`, `5`, `10`, or `20` discussions), eliminating the previous N+1 poll query pattern.
