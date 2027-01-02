# Element pickers find the register that holds elements

## Why

The inter-municipal facility picker on a connection's Edit form answered "No results". It asked this app's own register for `element`, which that register does not declare (`element` lives in the vng-gemma register), so the request got 404 `Schema not found: 'element'`. The standard version and module reference component pickers had been repointed one by one; the others were not.

## What changes

- Every property that references an `element` outside the vng-gemma register carries `x-external-register: vng-gemma` and `x-label-field: name`: the connection's inter-municipal facility, the usage's reference components and data entities, the module's standard versions, a scenario change's reference components, an architecture decision's elements, an application interface's standard versions and a process's reference process.
- A unit test fails when a new reference to `element` leaves the register out.

## Out of scope

The two Playwright scenarios of the story need the sandbox stack and stay with the e2e story that found the defect.
