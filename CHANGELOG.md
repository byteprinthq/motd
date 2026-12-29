# Changelog

## 1.0.5

- Byteprint is called Bloxent now, and its command `byp` is `blx`. Only the name changes: your settings and your data stay as they are
- The line "Bloxent by Zrzur" stands on every page of this extension and has to stay: without it the extensions of Bloxent stop until it is back. The panel goes on, and nothing is deleted or sent
- A fingerprint of its own shows that the extension is ours

## 1.0.4

- Quieter in the background: nothing runs on the schedule of the panel while nothing is planned or waiting
- What asks a node runs in the queue of the panel, no longer inside its schedule: a node that is slow holds up no schedule of a server, and one that does not answer is left alone for a while

## 1.0.3

- Every page of the panel starts faster: the addresses of Server List are only read when somebody asks for them

## 1.0.2

- Somebody added to the whitelist can start the server by joining within a minute, and somebody taken off it no longer can. Before, the door kept the list of the moment the page was last saved

## 1.0.1

- A server that was woken, started at once and stopped again right away no longer says "Starting" for a while
- Works with the extension Plans: per game, whether the page is there, whether joining may start the server, and whether it may have icons of its own
- Where Plans closes Automation on a server, this extension stops the empty server itself again instead of pointing to a page that is not there
- A server that runs but gives the list no answer no longer says "Starting" for ever: after some minutes the list says that it does not answer, and the page says what to switch on or off
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour

## 1.0.0

- A text, an icon, numbers and lines on hover for each state of a server that does not answer: off, starting, stopped for work, installing, suspended
- A preview while you write, buttons for colours, ready texts, values such as the next start
- Start by joining, for the whitelist or for everybody, with limits
- A text that invites people to join is only shown while joining can start the server
- Stop when nobody is on, not during a backup or other work
- A field that shows the colours, ready texts in seven languages
- When a machine has no ports set aside, or none left, the page says so first, and administrators read the steps
- Defaults, limits and a line of the owner that stays
- A restart rule of Automation is not named as the next start: it leaves a server that is off alone
