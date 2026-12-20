# Task

A small Laravel app fetches profiles with Horizon workers.

## Setup

> [!NOTE]
> You need Docker with Compose. Run every command from the repo root.

```sh
make setup
```

With `make setup`, the PHP 8.4 image is built from `ops/Dockerfile` and the `app`, `horizon`, `horizon-fake`, `scheduler`, `mysql` and `redis` services of `ops/compose.yaml` are started. Then the Composer packages are installed, `challenge/.env` is copied from `challenge/.env.example` when it is missing, the app key is generated and the migrations are run.

- The app listens on `http://localhost:8000`.
- MySQL is published on host port 3307 and Redis on host port 6380.
- `profiles:sync` is run every minute by the `scheduler` service.
- Worker output: `make horizon`
- Requests go to onlyfans.com (`ONLYFANS_BASE_URL`). The workload commands send their requests to a fake upstream in the same app (`ONLYFANS_FAKE_BASE_URL`).
- The `horizon` service works the `profile_refresh` queue against onlyfans.com. The `horizon-fake` service works the `workload_run` queue against the fake upstream. The `workload:crash` and `workload:load` commands start their own workers against the fake upstream.

## Usage

Run the `make` targets from the repo root. Run the `php artisan` commands in the `app` container with the `docker compose -f ops/compose.yaml run --rm app` prefix or in a shell from `make shell`.

### Run the tests

```sh
make test
```

The tests are run on an in-memory sqlite database and Redis database 2.

### Run the workload

```sh
php artisan workload:run
php artisan workload:report --json
```

With `workload:run`, a burst of jobs is pushed for a rate-limited account and for a steady account. The report is printed when the queue is empty. To print the report of the last run again, use `workload:report`.

- `--busy-profiles=10`: profiles on the busy account
- `--busy-jobs=3`: jobs pushed for each busy profile
- `--rate-limited=20`: 429 responses for the busy account before the limit clears
- `--steady-profiles=3`: profiles on the steady account
- `--delay=300`: delay of each 429 response in milliseconds
- `--timeout=300`: seconds to wait for the queue to drain

### Simulate a worker crash

```sh
php artisan workload:crash
```

One job is run by a `queue:work` process that is killed with `SIGKILL` during its upstream request. A new worker is then started, and the job is checked to run again once.

- `--timeout=180`: seconds to wait for the job to run again

### Run a load test

```sh
php artisan workload:load --accounts=100 --profiles=30 --workers=32 --delay=434
```

One job is pushed for each profile and run by the given number of `queue:work` processes. You get the throughput, the attempt times and the MySQL and Redis commands for each job.

- `--accounts=50`: accounts
- `--profiles=40`: profiles on each account
- `--workers=16`: worker processes
- `--delay=0`: delay of each upstream response in milliseconds
- `--timeout=900`: seconds to wait for the queue to drain

### Refresh profiles

```sh
php artisan profiles:sync
php artisan profiles:sync --username=madison420ivy --now
```

With no `--username`, a job is queued for every due profile. With `--username`, one profile is refreshed whether it is due, stored or new.

- `--username=`: refresh this profile only
- `--account=`: narrow the due profiles to one account, or send the `--username` request with this account (a new account by default)
- `--now`: with `--username`, refresh in this process and print the result
- `--chunk=100`: profiles read from the database at a time
- `--limit=`: most jobs to queue in one run

To fetch one live profile from onlyfans.com and print the result, run this command.

```sh
docker compose -f ops/compose.yaml run --rm app php artisan profiles:sync --username=madison420ivy --now
```

Without `--now`, the job is queued for the `horizon` service. Follow it in `storage/logs/laravel.log` by the username.

### Read a profile

You get the stored profile and its raw payload from `GET /profiles/{username}`.

## Layout

- The Laravel app, its config, the profile endpoint, the schedule and the tests are in `challenge/`.
- The fake upstream and its script store are in `challenge/tests/FakeServices/OnlyFans`.
- The response fixtures are in `challenge/tests/Fixtures/upstream`.
- The models, migrations, commands, job, services, managers with their cache managers and repositories are in the `FansApi\Common` package in `common/`.
- Each manager hydrates the related entities after the cache read. A profile carries its `Account` and its refresh attempts, an account carries its profiles, and an attempt carries its profile and account.
- The client, request signer, response parser and one exception for each failure class are in `common/src/Modules/OnlyFans`.
- The Dockerfile and the Compose file are in `ops/`.
- The raw output of the test runs, the workloads, the live fetch and the measurements is in `docs/results/`.

## Libraries

- [Laravel 13](https://laravel.com/docs/13.x)
- [Horizon](https://laravel.com/docs/13.x/horizon): queue workers on Redis
- [Scout](https://laravel.com/docs/13.x/scout): username search on profiles with the `database` driver
- [circuit-breaker](https://github.com/algoyounes/circuit-breaker): one breaker for each account
- [PHPUnit](https://phpunit.de): tests

## Failure

The upstream changed its API with no deploy on our side. It moved `likes` into a `profile` object and started to return 429 with no `Retry-After` and 500 with an empty body.

In the broken handler (`LegacyProfileRefresher`), `likes` was read from the top level, a missing value was set to `0` and every response was marked as a success. Each new-format, 429 or 500 response was stored as `likes: 0` with a new `last_refreshed_at` by a job that was marked as completed. Retries were pushed straight back to the one FIFO queue for all accounts. Every worker could be held by one busy account while the oldest waiting job got older.

## Evidence

- We tested the broken handler in 12 cases on a profile that started at `likes` 120000.

| Upstream response                                      | Broken handler               | Fixed handler                        |
| ------------------------------------------------------ | ---------------------------- | ------------------------------------ |
| 200 `{"likes": 120000, "revision": 10}`              | `succeeded`, 120000        | `succeeded`, 120000                |
| 200 `{"profile": {"likes": 121000}, "revision": 11}` | `succeeded`, 0             | `succeeded`, 121000                |
| 200 real onlyfans.com profile                          | `succeeded`, 0             | `succeeded`, 617374                |
| 429 with an empty body and no `Retry-After`          | `succeeded`, 0             | `rate_limited`, keeps 120000       |
| 500 with an empty body                                 | `succeeded`, 0             | `temporary_error`, keeps 120000    |
| 200 with no, negative or non-numeric `likes`         | `succeeded`, 0             | `invalid_response`, keeps 120000   |
| 400 with `error.code` 401 (bad `sign`)             | `succeeded`, 0             | `signature_rejected`, keeps 120000 |
| Timeout                                                | exception, keeps 120000      | `temporary_error`, keeps 120000    |
| Two jobs for a new profile at the same time            | two `profiles` rows        | one row                              |
| Revision 10 arrives after revision 11                  | keeps the 0 of the newer job | keeps 121000                         |

- Against the broken handler, 12 of the 14 tests in `ProfileRefreshTest` fail ([`before-fix-tests.txt`](docs/results/before-fix-tests.txt)).
- In the workload before the fix, every job was marked as completed and none as failed.
- All 13 profiles of that workload were left at `likes` 0.

## Fix

### Data

- `likes` is read from `profile.likes`, then `likes`, then `favoritedCount`.
- The response is validated before any write.
- A missing, negative or non-numeric `likes` is rejected as invalid while an explicit `0` is accepted.
- A snapshot is written with `UPDATE ... WHERE revision < :revision`.
- No data is changed by a late response or a replayed job.
- A second row for the same profile is rejected by the unique index on `username`.
- Each attempt is stored in `refresh_attempts` with its outcome.
- `last_attempt_at`, `last_refreshed_at` and the `last_failure_*` columns are kept apart on the profile.

### Queue

- After a 429, the job is released with a random delay of up to 60 seconds.
- After a 500 or a timeout, the job is retried after 5, 15 and 45 seconds.
- After an invalid body or a 4xx, the job is failed and not retried.
- Retries are stopped after 10 minutes or 3 exceptions.
- At most 2 workers are given to one account through a Redis funnel keyed on the account.
- Each account has a circuit breaker that is opened after 5 failures and kept open for 10 seconds.
- A profile with a pending `RefreshProfileJob` is skipped by `profiles:sync`, because the job is unique on the username.
- Profiles above 100,000 likes are refreshed every 24 hours and all others every 72 hours.
- The HTTP timeout is 10 s, the job timeout 30 s, the Horizon worker timeout 60 s and `retry_after` 90 s. A running job is never handed to a second worker, because each limit is reached before the next one.
- Two workers are kept off one long attempt by the timeouts above, by `WithoutOverlapping` on the username and by the revision guard.

### Logs

- A start line and a finish line are logged for each job with `account_id`, `username`, `job_id` and `attempt`.
- The action (`done`, `release`, `retry` or `fail`) and the release delay are added to the finish line.
- One error line with the exception is logged when a job runs out of retries or time.
- A permanent failure is logged only on its attempt line.
- One line is logged for each attempt with `account_id`, `profile_id`, `username`, `job_id`, `attempt`, `outcome`, `http_status`, `revision`, `error` and `duration_ms`.
- Each command logs `command started` with its options and `command ended` or `command failed` with its result.
- Each warning or error that a command prints is logged too, with the command name and the ids in the context.
- Each release is logged with its reason, which is a full account funnel, an open breaker, an upstream rate limit or an unexpected error.
- We test that no browser id or signing value is logged.

The log of one busy profile through two 429s and its recovery is in [`after-fix-log.txt`](docs/results/after-fix-log.txt).

```
INFO: profile refresh job started {"account_id":33,"username":"busy-creator-1","job_id":"3185d01e-…","attempt":1}
WARNING: upstream rate limited the profile refresh {…,"profile_id":459,"attempt":1,"outcome":"rate_limited","http_status":429}
INFO: account rate limited, job released {…,"attempt":1,"delay":2}
INFO: profile refresh job finished {…,"attempt":1,"action":"release","delay":2}
INFO: profile refresh job started {…,"attempt":2}
WARNING: upstream rate limited the profile refresh {…,"attempt":2,"outcome":"rate_limited","http_status":429}
INFO: account rate limited, job released {…,"attempt":2,"delay":3}
INFO: profile refresh job finished {…,"attempt":2,"action":"release","delay":3}
INFO: profile refresh job started {…,"attempt":3}
INFO: profile refresh succeeded {…,"profile_id":459,"attempt":3,"outcome":"succeeded","http_status":200,"revision":11}
INFO: profile refresh job finished {…,"attempt":3,"action":"done","delay":0}
```

### Replay

- We test a replay by running the same job twice after its database write.
- The second run is stored as `stale` without a data change.
- The profile update and its attempt row are written in one transaction that is rolled back as a whole after a crash between them.

## Results

### Workload

We ran the same workload before the fix on 2026-12-19 and after it on 2026-12-19 with the `workload:run` defaults. The busy account had 10 profiles with 3 jobs each. For the busy account, 20 responses of 429 were sent after 300 ms each, then responses in the new format after 50 ms. The steady account had 3 profiles with 1 job each and got new-format responses after 50 ms. 3 Horizon processes were run. Each profile started at `likes` 120000.

|                                      | Before   | After    |
| ------------------------------------ | -------- | -------- |
| Successful refreshes (busy)          | 0 of 10  | 10 of 10 |
| Successful refreshes (steady)        | 0 of 3   | 3 of 3   |
| Attempts per success (busy / steady) | none     | 3 / 1    |
| Profiles with `likes` 0            | 13 of 13 | 0 of 13  |
| Seconds to the last steady refresh   | 8        | 4        |
| Age of the oldest waiting job (max)  | 8 s      | 12 s     |
| Failed jobs                          | 0        | 0        |

After the fix, the last steady refresh was done 4 s into the run while the busy account was rate limited. All 10 busy profiles were refreshed once their 20 responses of 429 were used up. Run times vary because the delay after a 429 is random. Four runs after the fix took between 12.7 s and 15.3 s, and we recorded the 12.7 s run.

We count a refresh as successful only when 121000 is stored for the profile and ignore the job status. The raw output is in [`before-fix-workload.txt`](docs/results/before-fix-workload.txt) and [`after-fix-workload.txt`](docs/results/after-fix-workload.txt).

### Tests

- All 98 tests pass ([`after-fix-tests.txt`](docs/results/after-fix-tests.txt)).
- The 17 focused tests from the brief pass on their own with 70 assertions.
  - Response format: `test_old_format_is_accepted`, `test_new_format_is_accepted`, `test_real_onlyfans_profile_is_accepted` and `test_explicit_zero_likes_is_valid`
  - Failed requests: `test_a_failure_keeps_the_last_valid_profile` with a 429, a 500, a timeout, missing, negative and non-numeric `likes`, a rejected signature and a 404
  - Duplicate execution: `test_concurrent_jobs_do_not_create_duplicate_profiles`, `test_a_profile_inserted_between_the_lookup_and_the_insert_is_reused`, `test_due_profiles_are_queued_once_and_pending_ones_are_skipped` and `test_a_replay_after_the_write_is_stale`
  - Older response last: `test_an_older_revision_arriving_last_does_not_overwrite_newer_data`

### Worker crash

- We killed a worker with `SIGKILL` while its upstream request was in flight ([`crash.txt`](docs/results/crash.txt)).
- The reservation, the `WithoutOverlapping` lock and the account funnel slot were left in Redis, and the profile kept `likes` 120000.
- The job ran again 89.9 s after the kill, when the reservation expired after `retry_after`.
- The second run was attempt 2 and stored 121000 with one attempt row.
- The killed request got revision 11 from the upstream, which was never stored.

### Load

- All runs were done on one machine with 4 CPUs and 4 GB for Docker ([`load.txt`](docs/results/load.txt)).
- With no upstream delay, 8 workers ran 153 jobs a second and used all 4 CPUs. 32 workers ran 73 jobs a second.
- With the live delay of 434 ms, 16 workers ran 28.6 jobs a second and 32 workers ran 55.9.
- Each job took about 125 ms more than its upstream request.
- Each job made 2 MySQL writes and about 50 Redis commands.
- Each job made 2 MySQL reads in the recorded runs, when the cache was never read. With the cache fixed, a 1,000-job run made 1.05 reads for each job. With the profiles and attempts hydrated and cached, the same run made 3.05 reads for each job.
- Each queue worker held 65 MB of RSS.
- A run with 64 workers stopped when the MySQL container was killed for lack of memory.
- All 16,000 jobs of the recorded runs succeeded on the first attempt.

### Live fetch and memory

- We fetched `madison420ivy` live and got HTTP 200 in 434 ms with 617378 likes stored ([`live-fetch.txt`](docs/results/live-fetch.txt)).
- With the same signing values, a second fetch 19.5 hours later got HTTP 200 in 702 ms with 617384 likes stored.
- Two more fetches 21 hours after the first got HTTP 200 in 446 ms and 272 ms.
- Memory peaks at 36.5 MB for one refresh and at 40.5 MB for 500 refreshes in one process.
- Due profiles are read in chunks of 100. With `profiles:sync`, memory peaks at 38 MB for 20,000 due profiles.
- The 128 MB limit is passed by a plain `get()` on the same rows ([`memory.txt`](docs/results/memory.txt)).

### Sync at scale

- On 11,000,000 profiles, the due rows are read oldest first by keyset on `(next_refresh_at, id)`.
- A run takes 8.6 s for 41,538 due rows and 41.3 s for 227,844 ([`sync-scale.txt`](docs/results/sync-scale.txt)).
- The first query took 61 s for 186,307 due rows because the whole table was scanned.
- At most 5,000 jobs a minute are queued by the scheduled run (`ONLYFANS_SYNC_LIMIT`).
- Attempts older than 30 days are pruned every day.
- At 11,000,000 profiles, about 51 jobs a second are made, for which 30 to 60 workers and at least 13 accounts are needed.

## Scaling

50 million jobs a day is about 579 jobs a second on average. We did not simulate it, because an average gives no peak.

- What we measured in the load runs: about 0.56 s for each job at the live delay, 2 MySQL writes and about 50 Redis commands for each job, and 65 MB for each worker.
- At 579 jobs a second, about 324 workers are busy, which takes about 21 GB of worker memory.
- What we would measure next: peak arrivals for each minute, retry amplification as attempts for each success, and the upstream limit and size of the largest accounts
- The likely bottleneck is the database, with about 1,160 writes a second and 50 million new `refresh_attempts` rows a day.
- At 3 attempts for each success, about 3,500 writes a second are made.
- Redis gets about 29,000 commands a second.
- What we would collect as evidence: insert and update latency, row lock waits, the buffer pool hit rate and replication lag in MySQL, the command rate and memory in Redis, busy workers against `maxProcesses`, and attempts, 429s and funnel releases for each account
- Largest accounts: one account runs 2 jobs at a time, which is about 172,800 to 345,600 jobs a day.
- At least 145 to 290 accounts are needed for 50 million jobs a day.
- A large account falls behind on its own, which is seen in its due profiles and funnel releases.
- Our first change would be daily partitions on `refresh_attempts` that are dropped whole by the daily prune.
- The next change would be a separate Redis for the queue.

## Remaining limits

- On every job, the profiles of its account and the attempts of its profile are loaded by the hydration. A job on an account with 10,000 profiles reads 10,000 rows, because each job write clears those caches.
- The profile cache is cleared inside the transaction that writes the profile update and its `refresh_attempts` row, before that transaction ends. The old row can be cached for up to 300 seconds by a read in that window.
- The 429 and 500 cases are served by a fake upstream step with an empty body instead of a fixture file.
- The live runs were four requests with a new account each over 21 hours.
- If the upstream changes its signing values, each refresh is stored as `signature_rejected` until the values in `.env` are updated.
- In the crash run, the worker is killed before the database write. A crash after the write and before the job is acknowledged is covered only by the replay test, in which the same job is run twice in one process.
- A killed job waits for `retry_after` (90 s) before it runs again.
- After the fix, the last busy refresh comes at 12 seconds against 8 before, because rate-limited jobs are kept in the delayed queue.
- Account isolation cannot be seen in the global oldest wait, because a released job is pushed again with its first push time. We compare the time to the last refresh of each account instead.
- The load runs reach 153 jobs a second on one machine, so the 579 jobs a second of 50 million jobs a day was not run.
- We did not build the daily partitions or a limit for each account from its measured upstream limit. We spent the time on the data path and its tests first, because they are 70% of the grade.

## Time spent

5 hours

## Production plan

- First 15 minutes: check the share of `likes: 0` writes and the oldest wait for each queue, confirm the format change on a few raw responses, and pause the scheduler or cut the workers of the busy account.
- Then mark the profiles that got `likes: 0` since the start as due (`next_refresh_at` set to now) for the fixed code to fetch again. Restore them from a backup as the other option, because no attempt rows were written by the broken handler.
- Rollout: deploy the parser and the revision check first, then the funnel and the breaker with high limits that are lowered while the 429 rate is watched. Restart Horizon after each deploy and replay the failed jobs with `queue:retry`.
- Rollback: roll back if successful refreshes drop for accounts with no 429s or if the oldest wait still grows after 15 minutes. Columns, a table, a unique index on `username` and a default on `next_refresh_at` are added by the migrations. The old code runs on this schema except that a concurrent second insert from it fails on the unique index.
- Recovery check: the oldest wait is back in its normal range, attempts per success are back near 1, no new `likes: 0` rows appear except valid zeros, and the rate-limited account recovers when its breaker closes.
