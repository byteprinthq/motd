# Server List

People who open their Minecraft server list always read something useful, also while your server is off, starts, is stopped for work, installs or is suspended.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The Server list page with its switch, address and preview](art/page.webp)

## What you get

A page "Server list" on every Minecraft server (Java Edition):

- **A text of its own for each state**: two lines with colours, also free ones such as `§#ff8800`, an icon, the numbers shown, a text instead of the numbers,
  lines on hover, and what somebody reads who tries to join.
- **You see it as the game shows it** while you write, on a drawing of our own. The field itself shows the colours; codes are only seen by who asks for them. Ready texts to take, in seven languages.
- **Values**: `{name}`, `{next_start}`, `{reason}`, `{player}`. What stands in `[[ ]]` is left out when its value is not known: `Off.[[ Back at {next_start}.]]`
- **The next start** comes from the schedules of the server, from a rule of the extension Automation, or from the end you wrote down for the work. It names its time zone.
- **Stopped for work**: one switch, a reason and a time.
- **Start by joining**: somebody from the whitelist, or anybody if you want, tries to join; the server starts and the message says so. A list text that invites people to do that is only shown while it works: with starting
  by joining off, a limit reached or other work on the server, the list shows the default text. The preview shows both messages, and says what is in the way.
- **Stop when nobody is on**, after as many minutes as you like, but never while a backup, a schedule or another of our extensions works on the server. With the extension Automation this is a rule there, and this page only leads to it.

In English, Arabic, German, French, Spanish, Russian and Chinese. The game does not say which language a player reads, so you write one text. Texts nobody
changed are in the language the owner of the server chose in the panel.

## Every feature in pictures

### Switch it on and give out the address

One switch gives the server a second address. The page shows it and what still works on the old one.

![The switch to answer while the server is off, and the address for players](art/page.webp)

### See each state as the game shows it

Choose a state, such as Starting, and see the list entry and the join message.

![Preview of the list entry while the server is starting](art/states.webp)

### Start from a ready text

Ready texts come in seven languages. Nothing counts until you save.

![A ready text chosen, with buttons to save or discard](art/ready.webp)

### Write your own

Mark words and give them a colour or a style. Add the name, the next start or the reason of the work.

![The text editor with colour buttons and values](art/writer.webp)

### Icon, numbers and hover

Choose a picture, the numbers shown and lines that appear on hover.

![Fields for icon, player numbers, text and hover lines](art/icon.webp)

### Stopped for work

Give a reason and a time, and people read it while the server is off.

![The Stopped for work state with its ready texts](art/work.webp)

### Start by joining

Say who may start the server by trying to join.

![The choice of who may start the server by joining](art/wake.webp)

### Stop answering

The page asks before the second address stops working.

![Question whether to stop answering](art/stop.webp)

### Settings for the owner

The owner of the panel says what people may change.

![The settings of Server List in the admin area](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The Server list page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The Server list page on a phone">

## How it works, and what your players need

The port of your server is never touched. Docker takes it at the moment the server starts, and a program that sits there would make that start fail. So the program of
the extension Node opens another port, one the owner of the node set aside, and your server gets a second address with it. While the server runs, that address leads straight in.
While it does not, it answers by itself. **People have to use the new address**; the old one still works, but shows nothing while the server is off.

With a domain of your own nobody sees a port: the page shows the SRV record to add at your DNS provider.

## Install

You need Pterodactyl v2 and the extension [Node](https://github.com/bloxent/node), 1.1 or newer, with its program on each node.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/motd/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/motd

**Ports on each machine:** each server that uses this needs a port of its own there. From version 1.3 on, Node sets 20 aside when a node is connected. For a node that was
connected before, the page Node has "Set up ports" in the menu of the node: one command that does it. Open the ports it names (TCP) in the firewall and create no allocations there.

With an older Node, or for a range of your own, write this into `/etc/byteprint-node/config.toml`, above the first line in square brackets, and restart
the program with `systemctl restart byteprint-node`:

    motd_ports = "25700-25719"

As long as no ports are set aside, the page of each server says so before anybody switches it on; administrators read what to do there and on the page of the node.
When all ports are in use, both pages show how to make the range larger.

The port of each server has to stand in `server_ports` there, too: that is so for all servers from the day the program was connected, and new ones are added by the owner of the node.
The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

## Settings

As administrator open Admin, Extensions (`/panel/extensions`), and there the settings of Server List. There is no page of its own for this.

| Setting | At the start | |
| --- | --- | --- |
| What people may change | everything but the real address | Texts, numbers, hover, version, icon, work, waking, stopping, real address of players. One wrong tick at the last and nobody gets in, so it is off at the start. Administrators may always |
| A line of yours that stays | empty | Such as the name of your hosting. People see it in their preview and cannot remove it |
| Where your line stands | in the list | There it takes the place of the second line. Also possible: in the message when joining, on hover |
| People may let everybody start their server | on | Off: only names on the whitelist |
| Shortest time between two starts by joining | 10 minutes | For each server |
| Starts by joining a day at most | 12 | For each server. One address starts six a day at most, on all nodes together |
| Shortest time without players | 10 minutes | Before a server stops by itself |
| Default texts | empty | Empty: the texts that come along, in the language of the server's owner |

On the page of an egg you say whether its servers get this (at the start it is recognised), on the page of a node you switch it off for all servers there.

## Rights

| Right | |
| --- | --- |
| `ext.motd.view` | See the texts and the address |
| `ext.motd.change` | Switch it on and off, change texts and icons, say that the server is stopped for work |
| `ext.motd.wake` | Decide who starts the server by joining, and whether it stops when nobody is on. Also needs the right to start the server, and to stop it for the second |

## What leaves your panel

Nothing goes to other services. The program on the node asks your panel for a fresh answer while a server is off, at most every ten seconds for each server. When somebody tries to
join, it also sends the name that person wrote and the address they came from. The address is only kept as a hash with a counter, for a day; the name goes into the activity
log when it started a server. With the program from version 1.2, the names of the whitelist are given to it, so that it turns strangers away by itself. The whitelist lies on that machine anyway.
It looks at the whitelist again every five minutes, so a new name can start the server five minutes later at most.

## Limits

- **Names are not proven.** Before a server runs, nobody can check who somebody is; no login is accepted here. Whoever knows a name from your whitelist can start the server with it, within
  the limits above, but not get in.
- **To the server, everybody on the new address seems to come from the node.** A ban by IP address would hit all of them. The page can send the real address (PROXY protocol), but
  only for servers that have it switched on, otherwise nobody gets in. When a server has run for some minutes and the list still gets no answer,
  the list says so instead of "Starting", and the page says what to switch on or off.
- When the panel cannot be reached, people read the last text for "off", and nobody can start the server by joining.
- An invitation to join can be read up to ten seconds longer than it is true. Everybody reads the same list, so it is also read by people who are not on the whitelist
  and by an address that had its six starts of the day. A text of your own only counts as an invitation when you switch that on below it.
- "Nobody is on" counts only when the server itself says zero every minute, without a gap. A plugin that hides how many play makes it look empty: do not use the option then.
- The panel looks once a minute whether an address changed hands. If you make a port that is set aside here an address of the panel all the same, the server that used it gets another
  port for its players within that minute: tell them.
- Stopping needs the number of players. A server that does not tell it (`enable-status=false`) is never stopped, and the page says so.
- The panel's own activity page shows its sentences only in English. With any other language it needs the extension Languages; the page of this extension does not.
- A server that was stopped by hand can be woken like any other. Switch on "Stopped for work" when it has to stay off.
- Bedrock Edition is not supported; its list asks in another way.
- Colours from `§#` need Minecraft 1.16 or newer.
- Tried with a pretended game server and a small client of our own (`tests/client.php`), not with the real game.

## With Plans

With the extension [Plans](https://github.com/bloxent/plans) you decide per group of eggs whether a server has this page at all, whether joining may start it (and whether it may be stopped when nobody is on)
and whether it may have icons of its own. Lowering takes nothing away: addresses that exist keep answering with their texts, and pictures already chosen are still shown. While joining is not given, or the page is closed,
joining does not start the server and it is not stopped for being empty. What was set is kept and works again once you open it. Without Plans nothing changes. `tests/plans.php` tries this with a stand-in.

## Remove it

    blx remove motd

The ports are closed on all nodes that answer at that moment, and what people wrote is deleted. To be sure, run `php artisan motd:close` before: it says when a node did
not answer. If you only switch the extension off, the ports close as well, the texts stay, and the same addresses come back within five minutes after you switch it on again.

## Build it yourself

    blx dev

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
