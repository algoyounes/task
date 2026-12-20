# AI use

## Tools

- I used Claude Code (Claude Opus 5.5) in the terminal for the code, the tests, the docs and the workload runs.
- I design the solution workflow
- I defined the architecture, the directory structure, the layers (commands and jobs, services, managers with cache managers, repositories) and the coding style. Claude Code wrote code inside that design.
- I used no other AI tool.

## What I checked

- I read each AI change before I merged it.
- I ran all 98 tests in the Docker `app` image (`docs/results/after-fix-tests.txt`).
- I ran the same workload before and after the fix and compared the stored rows as well as the job counts.
- I loosened the revision guard on purpose and saw the replay test fail.
- I killed a worker with `SIGKILL` during its request and checked that the job ran again once (`docs/results/crash.txt`).
- I checked the request signing against a request captured in a browser and sent four live requests for `madison420ivy` over 21 hours (`docs/results/live-fetch.txt`).

## Wrong suggestions I caught

- Walk through wrong way to resolve the challenge
- The first solution kept the broken handler next to the fixed one. I removed the legacy handler and kept one refresh path.
- The jobs called the database directly. I put every call behind a service.
- Profiles were saved with `firstOrCreate` and accounts were looked up by display name. I split it into `find` and `create` and look accounts up by id only.
- Callers read model attributes directly. Models and DTOs now expose getters only.
- The refresher interface was to be removed with the legacy handler. I kept `ProfileRefresherContract` between the account guard and the refresh service.
- `workload:run` was moved to its own `queue:work` processes and took 42 s against 11 s on Horizon. I kept it on a second Horizon service with the fake upstream.
- After a failed refresh, the profile stayed due and was queued again every minute.
- Any unexpected error in the account guard was logged as "rate limited".
- The cache managers wrote profiles and accounts that were never read back, because Laravel 13 sets `cache.serializable_classes` to `false`. A check that the Redis keys existed missed it.
- In tests, the array cache returned the same object to two concurrent refreshes, which hide a bug.
- Restored zero profiles from `refresh_attempts`, which holds no likes.

## Not verified

- A crash after the database write and before the job is acknowledged. Only the replay test covers that point.
- 50 million jobs a day. The load runs reach 153 jobs a second on one machine with 4 CPUs.
