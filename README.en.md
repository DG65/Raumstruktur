# Raumstruktur

![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue)
![Module version](https://img.shields.io/badge/Modul_Version-0.7.0-blue)
![Symcon version](https://img.shields.io/badge/Symcon_Version-9.0%2B-blue)
![License](https://img.shields.io/badge/License-PolyForm_Noncommercial_1.0.0-lightgrey)
![Check Style](https://github.com/DG65/Raumstruktur/actions/workflows/check-style.yml/badge.svg)
[![PayPal](https://img.shields.io/badge/PayPal-Me-blue?logo=paypal)](https://paypal.me/DietmarGureth)

German version: [README.md](README.md)

**DG65-Toolkit Raumstruktur** (German “Raumstruktur” = room structure) — makes the floors and rooms of
the object tree machine-readable and, if wanted, creates them as a category skeleton. Until
13 October 2026 the module was called “Katasteramt” (before that “StrukturHub”) and was renamed after its
function: PHP class and module folder `Raumstruktur`, function prefix **`RAUM_`** (formerly `STRUKT_`), repository
`DG65/Raumstruktur`. The GUIDs of library and module stayed the same, so existing instances keep their
properties when switching. The contract `RAUM_GetStructure()` returns the same format as
`STRUKT_GetStructure()` did.

Symcon offers no configuration framework for the object tree — every installation arranges
rooms, floors and devices differently, so other modules cannot group devices reliably.
**Raumstruktur** makes an existing object tree structure machine-readable so that partner modules
(room meter assignment, dashboard grouping, load management grouping, …) can query it automatically instead
of building their own heuristics.

## Three functions

- **v0.1 — information about what exists, read-only.** In the form you tell the module once where your
  structure lives (the root category of the rooms, and which subcategories are floors). Raumstruktur provides
  that as a contract. It creates nothing and rebuilds nothing — safe to install. It also recognizes composite
  floor.room numbers (“1.11 Office” = floor 1, room 11) as common in public buildings.
- **v0.2 — create structure.** Creates floor/room categories following the toolkit convention — panel
  “🏗️ Create structure” in the form. All terms are freely selectable (floor/storey/level, room/office/suite),
  in bulk via prefix + number range (private or commercial), with the number before or after the name
  (“101 Office” / “Office 101”), before the name also with a period (“1. Upper floor”) or as a composite
  floor.room number taken from the assigned floor (“1.01” to “1.20”). It creates categories only — **no**
  device instances/links (you link those yourself as usual). Idempotent: creating again with the same rows creates
  no duplicates. It builds on the v0.1 contract (what it creates is read correctly by v0.1, including the room number
  that can be derived from it, see the `number` field below).
- **v0.4 — the name check.** Checks floor/room names for consistency — panel “🏛️ Name check” in the
  form. Purely **descriptive**: the majority of your own names determines what “the convention” currently
  is, nothing is prescribed (no own installation as the norm). It checks number position, capitalization,
  duplicate and very short/cryptic names. It shows suggested corrections but renames **only** the rows you ticked
  (`IPS_SetName()`) — nothing happens automatically.

## Setup assistant (since 0.14.0, Symcon 9.1 and later)

On a fresh instance the assistant opens by itself, otherwise use “🧭 Setup assistant” at the top of the
form. 1. Choose the category that holds your rooms, or enter a name for a new one. 2. Tick your floors.
3. In the table, tick for each room the floor it is on. A further floor or room is added with “+”; what
is already there is ticked. 4. Check the summary. Only “OK” creates the missing categories and fills in
the form; “Apply changes” saves it. Existing categories are not changed, unticking deletes nothing.

## Details per room (since 0.8.0)

Panel “🌡️ Rooms: sensors, window direction, room data”: per room a temperature sensor, a humidity
sensor, the orientation of the windows (several possible, e.g. “S, W” or “166°”), area, height and
heating surface (underfloor heating, radiator, both, other, none of its own – also for rooms that are
only warmed by neighbouring rooms). Balconies, terraces, carports or gardens are marked as **outdoor
area** in the column “Indoor/outdoor”: their sensors are passed on as outdoor values, heating surface and
height do not apply. Everything is optional. “💡 Fill in suggestions” fills only empty fields in the open
form: sensors from the variables of the devices in the room (directly linked ones first, room
sensors before generic values; no setpoints or appliance temperatures; outdoor sensors only in outdoor areas), orientation from
room or folder names and the info field. It is saved only with “Apply”, only in this instance;
nothing in the object tree is changed. Suggestions are guesses and need checking.

## Thermostats and further sensors (since 0.9.0)

Panel “🔥 Rooms: thermostats and further sensors”: tick the thermostats or room controllers and the
additional temperature/humidity sensors found in your rooms; add devices that are not linked in a room
as own assignments. It only assigns – no device is switched or set. Contract since 1.5 per room:
`thermostatInstanceIDs` (always empty outdoors), `temperatureIDs` and `humidityIDs` (leading sensor
first; `temperatureID`/`humidityID` = first entry or `0`), `outdoorTemperatureIDs`/`outdoorHumidityIDs`
for outdoor areas.

## Assign devices: room and trade (since 0.10.0)

The section “🗂️ Assign devices” lists every device with a suggested **room** and **trade** (lighting,
heating, shading, sockets, energy, security, room climate, ventilation and cooling, water and garden,
household appliances, multimedia, vehicles and charging, since 0.17.0 system and administration). The room comes from an existing link, the
name or the category; the trade from the device type, the category or the name. Suggestions only count
once you confirm them. Assignments are saved immediately; nothing in the object tree is moved, renamed
or created.

Each device shows when it last sent a value. Identical names are pointed out: one device can exist
through two connections, for example a plug and a cloud account. What is plugged in counts more than
the plug.

Single data points (MQTT values sharing a topic branch with others, and Modbus addresses), tiles, helper instances and instances without variables
are not listed. Demo and test objects get no suggestion.

**System and administration** is for tools that concern the system itself, such as this module, archive
maintenance or installation documentation. They are listed even without variables and are suggested
without a room.

**Sub-trades** (since 0.18.0) exist where they bring order:

| Trade | Sub-trades |
|---|---|
| Heating | heat generator, room control |
| Energy | grid and tariff, generation, storage, meters and measurement |
| Security | alarm and smoke detectors, cameras, access |

They are optional: a device may stay directly in its trade (the field “general” in the tile). The trade view
then reads trade › sub-trade › room. A device with two jobs, such as a hybrid inverter, gets one of them.

Other modules get a device only once it has a **trade and a room** – for devices that belong to the
whole house that is “no room (central or whole building)”; “do not show” needs no room. That is why
A device that belongs to a whole floor (central switch, heating manifold) is assigned to the **floor**
instead of a room (since 0.16.0): drag it onto the field “whole floor” below the floor in the tile, or
choose “Ground floor (whole floor)” in the list. A floor does not become a room that way.

“Confirm all suggestions” and “✓” in the tile take complete suggestions only (since 0.15.1). Anything
saved incompletely is marked with ⚠️.

## Assigning by drag and drop (since 0.12.0)

The instance has its own tile in the tile visualization (Symcon 7.1 and later). Every room – or every
trade – is a field, the devices are cards in it. With the mouse you drag a card to another field; on a
tablet or phone you tap cards and then the field. That confirms room and trade as shown on the card.
Cards with the same name also show their folder (since 0.15.2).
“✓” on a field confirms all complete suggestions in it, “Undo last change” takes back the last step. The tile
changes nothing on the objects themselves. With Symcon 9.1 and later it can also be opened full screen
(since 0.14.0); before that, enlarge it in “Edit layout”.

Since 0.15.0 the tile can show your own logo at the top left: choose an image in the section
“🖼️ Logo in the tile” (PNG, JPEG, GIF or SVG, up to 300 KB) and click “Apply”. Dark logos get a light
background, which you can switch off.

## Own rooms and trades (since 0.13.0)

If something is missing, add it in the tile: “+ Room” creates a room category under the chosen floor,
“+ Trade” a trade of your own (for example aquarium or pool). Own trades can also be added in the form.
They are suggested when a category has that name or the device name mentions it, and they appear in the
trade view. Removing one leaves its devices without a trade. A room just added and still empty can be
taken back with “Undo last change”.

## Views by rooms and trades (since 0.11.0)

From the confirmed assignments the section “🧭 Views” creates links: in your room categories only what
is missing there, and a trade view as a separate tree (trade › room). “Preview” shows what would be
created; only then “Create views” creates it. The module changes and removes only links and categories
it created itself. Changed assignments are applied on the next run, “Remove views” takes everything
back. Your devices are not moved.

## Contract `RAUM_GetStructure($id): string`

The return value is a **JSON STRING** (not a PHP array) — the caller uses
`json_decode(RAUM_GetStructure($id), true)`.

```json
{
  "contractVersion": "1.9",
  "instanceID": 12345,
  "structureChangedAt": 1787900000,
  "levels": [ { "key": "eg", "label": "Erdgeschoss", "categoryID": 23050, "order": 0, "number": null,
                "tradeDevices": [ { "instanceID": 30200, "trade": "shading" } ] } ],
  "rooms": [
    {
      "key": "kueche",
      "label": "101 Küche",
      "level": "eg",
      "categoryID": 51304,
      "order": 0,
      "roomType": "kueche",
      "number": "101",
      "deviceInstanceIDs": [30131, 27898, 48294],
      "temperatureID": 41234,
      "humidityID": 0,
      "orientationDeg": [180, 270],
      "areaM2": 14.5,
      "heightM": null,
      "heatingSurface": "floor",
      "heated": true,
      "outdoor": false,
      "outdoorTemperatureID": 0,
      "outdoorHumidityID": 0,
      "thermostatInstanceIDs": [55157],
      "temperatureIDs": [41234],
      "humidityIDs": [],
      "outdoorTemperatureIDs": [],
      "outdoorHumidityIDs": [],
      "tradeDevices": [ { "instanceID": 30131, "trade": "light" } ]
    }
  ],
  "trades": [ { "key": "light", "label": "Lighting", "own": false } ],
  "centralDevices": [ { "instanceID": 20001, "trade": "heating" } ]
}
```

The field names and the values `roomType`/`key` are identifiers of the contract and are never translated; the
labels (`label`) are the names you gave the categories.

- **`key`** (levels AND rooms) is guaranteed: only characters from `[a-z0-9_]` (umlauts transliterated),
  **unique across levels AND rooms** (one shared namespace) and **stable across renaming** — the key is derived from
  a category’s name the first time it is captured and then bound permanently to its `categoryID`, never
  recalculated from the current label on every call. Consumers may create permanent idents/variables from it
  (e.g. `kueche_sum_power`) without a later rename in the object tree orphaning them.
- `deviceInstanceIDs` is already **deduplicated and cleaned of dead/unnamed links** — consumers do not have to
  solve that again. A link whose target is a **variable** (instead of an instance) is resolved to its **parent
  instance** (e.g. a “light” link directly to a switch variable of an actuator) — only a link/variable with no
  instance parent at all is ignored. It is calculated live from the current object tree on every call (no caching) —
  with an unchanged object tree and unchanged floor selection the method deterministically returns the same result.
- `levels` is empty if no floor level has been confirmed; `rooms[].level` is then `""` (rooms lie directly under
  the root category).
- `order` is the order set by the user in the Symcon object tree (console drag & drop) — more robust than array
  order or alphabetical sorting by `key`/`label`.
- `roomType` is a **heuristic best-effort derivation** from the room name (e.g. for icon selection; German and
  English room names are recognized), `null` if not recognized — not a technical value, only a display aid.
- `number` (levels AND rooms, since `contractVersion` 1.1) is a **heuristic best-effort derivation** of a floor/room
  number from the name — the number may stand before or after the name (“101 Kitchen”/“Kitchen 101”), with or
  without a separator, and composite floor.room numbers (“1.11”) count as one number. **String, not number** (leading
  zeros are kept), `null` if no number is recognizable. Works for every category, not only those created via
  “Create structure” — intended e.g. for consumers that want to derive device idents from the room number.
- Since `contractVersion` 1.6 the **trades**, confirmed assignments only (never suggestions): `trades`
  lists all trades of the instance (`key` is stable, your own are `own<n>`; `label` is English for
  the built-in ones and your name for your own), each room has `tradeDevices` and devices without a room are in `centralDevices`, each as
  `{instanceID, trade}`. `tradeDevices` may contain devices that are not (yet) in `deviceInstanceIDs`,
  which only counts what is linked.
- Since `contractVersion` 1.7 every floor in `levels` has `tradeDevices` too: devices that belong to the
  whole floor. They are neither listed with rooms nor in `centralDevices`.
- Since `contractVersion` 1.8 there is the built-in trade `system` (system and administration).
  Consumers that operate or switch devices by trade should be able to skip it.
- Since `contractVersion` 1.9 **sub-trades**: every trade in `trades` has `subTrades` (`{key, label}`,
  mostly empty; `heating`: `source`, `room`; `energy`: `grid`, `generation`, `storage`, `metering`;
  `security`: `alarm`, `cameras`, `access`), and every entry in `tradeDevices` and `centralDevices` has
  `subTrade` (empty = directly in the trade). `trade` stays the main trade.
- `structureChangedAt` changes **only** if `levels`/`rooms`/`trades`/`centralDevices` have actually changed in content since the last call
  (internal hash comparison) — consumers can poll/compare this single value instead of diffing the whole JSON.
  There is **no** push mechanism (no event/message on change).
- `instanceID` is the ID of this Raumstruktur instance (debugging/logging).
- Always call it behind `function_exists('RAUM_GetStructure')` — every partner module is optional, without
  Raumstruktur installed every other module keeps working unchanged.

Since `contractVersion` 1.2 each room carries **only details the user has saved** (never
suggestions): `temperatureID`/`humidityID` = variable ID, `0` = not given or the variable no longer
exists; `orientationDeg` = list of directions the windows face, whole degrees, 0 = north,
90 = east, `[]` = not given; `areaM2`/`heightM` = number or `null`; `heated` = `true`, `false` or
`null`; since 1.3 `heatingSurface` = the room’s own heat emitter: `floor`, `radiator`, `floor_radiator`,
`other` (other or type not given), `none` (none of its own), `""` (not given) – `heated` follows from it; since 1.4 `outdoor` = `true` (outdoor
area), `false` (indoor) or `null`. If `true`, `temperatureID`/`humidityID` are `0`, `heightM` is `null`,
`heatingSurface` is `"none"` and the sensors are in `outdoorTemperatureID`/`outdoorHumidityID`
(otherwise `0`). The variables are not checked for freshness.

## Sorting the originals (since 0.15.0)

The section “🗄️ Sort the originals” moves the objects themselves into a fixed structure:

```
Devices               by technology: Z-Wave, Shelly, Zigbee, Matter, Modbus …
Modules and services  calculations, forecasts, tools
Controls              flow plans · logic plans · PHP scripts
Visualization         tiles · IPSView (views, templates) · charts
```

1. “🔍 Suggest and simulate” lists what is recognized for certain and shows the result as a tree.
2. Change the ticks and use “🌳 Simulate my selection”.
3. “✅ Execute” moves exactly the simulated selection. Create a Symcon backup first.
4. “↩️ Undo last sorting” puts everything from the last run back.

Loose objects on the top level (can be switched off) and the folders you choose are checked. To try it
out, switch off the top level and choose only a test folder. Left alone: everything that
belongs to an instance or variable, connections, core and dummy instances, objects with an identifier,
images, sounds and documents. An object taken from a room leaves a link there.

Object IDs do not change. **Scripts that search by name or place may no longer find things.** If a
script searches for a name literally or uses its own place in the tree, the object is not ticked.
Scripts that walk all children of a folder or build the name at runtime are not detected.

“Sort new objects automatically” (off by default) runs hourly, only after you have simulated and
executed once with the same settings, and only for new objects. Deselected and undone ones stay.

## Multiple instances

Several Raumstruktur instances are explicitly allowed (e.g. main house + outbuilding with a separate root
category) — **no singleton assumption**. Consumers iterate over ALL instances of
`IPS_GetInstanceListByModuleID('{CA700334-0982-F356-0617-6952868137E9}')`, not only the first one found.

## What Raumstruktur does NOT do (v0.1)

No automatic floor detection — on the same level as floors there may also be trade categories (energy,
heating, test, …), which cannot be guessed reliably. The user confirms once in the form which categories are
floors.

## Form and language

The sections “Structure read in”, “Create structure” and “Name check” can be expanded, collapsed, hidden and
reordered in the collapsed section “🪟 Form: layout”. The module is bilingual (German/English) and follows the
language set in Symcon; identifiers and the contract are unaffected.

## License

PolyForm Noncommercial 1.0.0, see [LICENSE](LICENSE). Donations welcome:
[paypal.me/DietmarGureth](https://paypal.me/DietmarGureth).

---

Part of the **DG65-Toolkit** — self-contained, domain-free Symcon building blocks by DG65, with no energy
focus. Sibling modules: Formularschutz (form protection), Messwertrechner (measurement calculator), Gerätetausch
(device swap), Anwesenheitssimulation (presence simulation), Automat, Batteriewächter (battery monitor). Not an
NRG-Stack module; the `RAUM_GetStructure()` contract is meant for any module (first consumer: Automat).
