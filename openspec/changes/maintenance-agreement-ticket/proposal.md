# A planned update opens a ticket the client agrees on

## Why

An environment maintenance window already holds the client's answer (REQ-MSR-006), but nothing gave the client a ticket to answer on. Staff set the answer by hand after a mail or a call. The portal's agree action (portaliq client-environment-status, task 5, REQ-CES-007) answers a pipelinq request ticket, so each planned window needs one.

## What changes

- A planned window on a client environment gets one pipelinq request ticket for that client, waiting on the client. The ticket names the window through pipelinq's `externalSystem` (`stackiq-maintenance`) and `externalKey` (the window's uuid); the window links the ticket and reads `awaiting`.
- When the client gives "Akkoord geven" on that ticket in the portal, the window reads `agreed`, with the moment and, when pipelinq's approval message names the person, who agreed.
- Both steps run in a queued job (`MaintenanceAgreementJob`), outside the save that triggered them (ADR-078).

## Design

- D1. The link is pipelinq's generic external key, so pipelinq needs no stackiq field. The pair is also the idempotency key: a retried job finds the ticket it opened and opens no second one.
- D2. The ticket is created `new` and moved to `awaiting_customer` with OpenRegister's `transitionAsSystem` (app `stackiq`), because pipelinq's lifecycle starts every ticket at `new`.
- D3. The listener only queues. The job tries three times, five minutes apart.
- D4. The write-back reacts to pipelinq's approval message (an inbound portal interaction under the request with the words "Akkoord gegeven."), not to the request's status, because staff can also move a request back to the handler.

## Out of scope

- Asking to move a window: the portal already opens a separate ticket for that (portaliq task 5, built 14 Dec 2026).
- The approver's name on pipelinq's approval message: a pipelinq story. Until it lands, the window records agreed and the time, without a name.
