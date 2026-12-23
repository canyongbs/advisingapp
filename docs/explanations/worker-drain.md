# Worker Drain

Worker tasks hold ECS scale-in protection while they run jobs. Without a drain, a busy task would keep renewing that protection and keep taking work, so a deployment or scale-in could wait on it indefinitely. The drain stops a task taking new jobs once ECS wants it gone, lets its current jobs finish, then releases the protection.

## When a task drains

Each worker task runs a drain watcher (`php artisan ecs:worker-drain-watch`, its own s6 service). About every 10 seconds (randomised between 8 and 12, so tasks started together do not call ECS at the same instant) it checks whether ECS wants the task gone:

- **Deployment:** another deployment has replaced the one that started the task, seen on two successful checks in a row (a failed check, or a check made while a manual drain was under way, starts the count again), made after the watcher has been running for a minute, so a task a rollback has just started never drains on reads from before the rollback. The task's own deployment must still be listed and either a newer deployment must be listed too (the primary one, or one that took over from it before the circuit breaker rolled back to an older deployment), or the watcher has seen a newer one listed before (ECS stops listing a failed deployment once it has no tasks), or it must have been marked failed by the deployment circuit breaker, which rolls back to the last completed (older) deployment. An ECS read that has not yet caught up with a new deployment lists it as the newest one, or not at all, and never as failed, so it never makes a new task drain. Every task the primary deployment is starting must also be running, and at least one must be unless the service wants none, so the service is never left with no workers; a primary deployment the circuit breaker has marked failed never counts. If the new tasks keep failing to start, the old tasks keep working; once the circuit breaker rolls back, their deployment is primary again, and any task the failed deployment did start drains once the rollback's tasks are running.
    - Protected tasks still count towards the most tasks ECS runs during a deployment (the service's maximum percent of its desired count), so if replaced tasks already fill that limit, for example when a deployment starts before the tasks of the one before it have drained, or the desired count drops during a deployment, ECS has no room to start the new tasks. When the primary deployment's tasks are not running (ECS may report that it wants none, having no room for them), ECS is not starting any task, and the service's running tasks are at that limit, the tasks of the oldest replaced deployment drain anyway, as they would have without this wait, so the rollout can go on. Any newer replaced deployment keeps taking jobs meanwhile; if there is none, no task takes jobs until the new ones start, as before this wait existed.
- **Scale-in:** the service has a single deployment, has had more tasks ECS intends to keep running than its desired count for at least 30 seconds of consecutive successful checks (a failed check, or a check made while another drain was under way, starts the 30 seconds again), and this task is one of the least busy (earliest protection expiry).
    - Excess that ECS deals with itself does not count: an unprotected task (ECS stops it) or an unhealthy one (ECS runs an extra task while replacing it).
    - Tasks claim drain slots in the landlord cache, so no more tasks drain than the scale-in needs. A task ECS can already stop (including one that has finished draining) does not hold a slot, since it is already left out of the excess. A draining task keeps its slot through failed checks while ECS still lists it, for up to 30 minutes, so another task does not drain in its place.
    - If the task's deployment is replaced before a scale-in drain has started releasing protection, the drain becomes a deployment drain, keeping its start time; if that fails, the scale-in drain stays as it was.

`php artisan ecs:worker-drain` drains a task by hand, and `--cancel` resumes it. Draining a task that is already draining leaves that drain as it is.

## What a draining task does

1. Writes the drain file (see `App\Support\Ecs\WorkerDrainState`), which keeps the healthcheck passing while the autoscaler is stopped, for up to 30 minutes from the start of the drain.
2. Stops the `queue-autoscale` s6 service. The manager sends SIGTERM to its workers, which finish their current job and take no more. s6 does not restart it.
3. Once the manager has exited and no `queue:work` process is left, releases the task's scale-in protection, so ECS stops the task straight away.

A scale-in drain that is no longer needed (ECS stopped another task, or the desired count went back up) is cancelled: the watcher starts `queue-autoscale` again and the task takes jobs. A deployment drain is not cancelled, unless the circuit breaker rolls back to the task's own deployment, once the watcher sees that deployment as primary again on two checks in a row. Before the drain has started releasing protection, the task then takes jobs again rather than leaving the service short of workers, and the drain does not start releasing protection between those two checks. After, ECS may already be stopping the task, so it cannot take jobs again; instead its drain file is aged past the 30-minute limit, so the healthcheck fails and ECS replaces it with a task that takes jobs. No drain is cancelled once it has started releasing protection. The drain records that the release has started before it asks ECS, so this holds even if recording the release itself fails; the watcher then asks ECS again on each check until the release is recorded. Cancelling, releasing protection and starting a drain all share a task-local lock, so a cancellation can never restart the workers while protection is being released, and an automatic drain never interleaves with `ecs:worker-drain`.

Any failed check (AWS, task metadata, cache, a protection release ECS refuses, or an s6 status that cannot be read) changes nothing, so the task stays protected and never cuts off a job. A check that keeps failing the same way is logged once, then `Worker drain checks are working again` is logged when it recovers.

## Timings

- A healthy drain is over within about 21 minutes: the manager waits at most 1200 seconds for its workers, then the release and stop take about a minute.
- If the drain file is still there after 30 minutes, something is stuck (for example the watcher keeps crashing). The healthcheck then fails and ECS replaces the task, and the watcher reports `WorkerDrainOverdueException` once. A task marked for replacement is aged past the limit on purpose, so it is not reported.
- This includes a manual drain left in place: about 30 minutes after `ecs:worker-drain`, the task is replaced unless the drain was cancelled first.

## ECS API usage

ECS API calls are free but rate-limited per account and Region, and the limit is shared with the console, deployments and Application Auto Scaling. Most checks make a single `DescribeServices` call, and none is made during a manual drain or once a drain has been marked for replacement. The task list, task health and protection (`ListTasks`, `DescribeTasks`, `GetTaskProtection`) are only fetched when the service has more tasks running than desired.

## Related protection behaviour

- Jobs with no `$timeout` of their own are protected for the worker timeout of their queue, so nearly every job protects its task.
- Jobs run in-process rather than by a queue worker (`dispatchSync()`, and the web container's `background` connection) never protect their task: only worker tasks drain and release protection.
- Concurrent protection requests on one task are serialised with a file lock, so a shorter request cannot replace a longer protection window.
