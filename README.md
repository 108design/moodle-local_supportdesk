<p align="center">
  <img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/branding/logo.svg" alt="Support Desk logo" width="125" height="125">
</p>

# Support Desk for Moodle

Manage support requests inside Moodle. Users create tickets, follow their status
and reply to the support team. Staff organise tickets by support area, assign them
to colleagues, and manage the conversation in one place.

## Screenshots

<details>
<summary>View screenshots (8)</summary>

Click a preview to open the full-size screenshot.

<table>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/01-overview.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/01-overview.png" width="300" height="225" alt="Search tickets and change their status directly in the list"></a><br>
<sub>Search tickets and change their status directly in the list</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/02-conversation.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/02-conversation.png" width="300" height="225" alt="Ticket conversation and controls for the support team"></a><br>
<sub>Ticket conversation and controls for the support team</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/03-requester.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/03-requester.png" width="300" height="225" alt="The same conversation as the requester sees it"></a><br>
<sub>The same conversation as the requester sees it</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/04-detail.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/04-detail.png" width="300" height="225" alt="Support replies with email and Moodle notification details"></a><br>
<sub>Support replies with email and Moodle notification details</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/05-admin-settings.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/05-admin-settings.png" width="300" height="225" alt="Site settings for team visibility, voice messages and ticket access"></a><br>
<sub>Site settings for team visibility, voice messages and ticket access</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/06-admin-notifications.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/06-admin-notifications.png" width="300" height="225" alt="Fallback support email address and copies of ticket notifications"></a><br>
<sub>Fallback support email address and copies of ticket notifications</sub>
</td>
</tr>
<tr>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/07-department.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/07-department.png" width="300" height="225" alt="Department settings for full email content, direct links and team members"></a><br>
<sub>Department settings for full email content, direct links and team members</sub>
</td>
<td align="center" width="50%" valign="middle">
<a href="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/08-department-form.png"><img src="https://raw.githubusercontent.com/108design/moodle-local_supportdesk/main/docs/screenshots/08-department-form.png" width="300" height="225" alt="Guidance for people requesting access to a course"></a><br>
<sub>Guidance for people requesting access to a course</sub>
</td>
</tr>
</table>

</details>

## Features

- Private tickets with status, priority, assignment and conversation history.
- Support areas with configurable teams and coloured badges.
- File attachments, pasted screenshots and optional audio recording.
- Email and Moodle notifications for requesters and support staff.
- Search across pages and open a filtered ticket list from any statistic.
- An interface that follows the installed Moodle theme.

Support Desk supports Moodle 4.5 to 5.3.

## Installation and staff access

1. Install the plugin as `local/supportdesk` below Moodle's plugin directory.
2. Complete installation through **Site administration → Notifications**.
3. Assign the **Support** system role to your support staff under
   **Site administration → Users → Permissions → Assign system roles**.
4. Configure the plugin settings and create the required support areas.

The Support role permits ticket management, assignment, replies and attachment
access. It does not grant general Moodle administration rights. Support-area
administration requires its separate management permission. The plugin settings
let you select which support roles are available for ticket assignment.

Support Desk is installed separately from Academic Ticket System; existing tickets
from that plugin are not imported during installation.

## Creating and following tickets

Sign in to Moodle and open Support Desk. Create a ticket with a subject, support
area and issue, choose a priority from the badge radio buttons, and add any files
that help explain the request. Screenshots
pasted into the description or reply field join the attachment list. Files are
uploaded when you submit the form; you can remove them before submitting.

Where supported by the browser, the audio control can record a message after you
grant microphone permission. Review the recording before submitting it.

Users can view and reply to their own tickets. Support staff can manage tickets
across support areas. The same access rules apply to ticket and reply attachments.

## Finding tickets

**Active** shows all tickets that still need attention. Closing a ticket moves it
to **Archive** with its conversation and attachments. Reopening it brings it back
to **Active**. Choose **All** to search both views. Administrators can change the
**Default ticket view** in the Support Desk settings.

Search checks the subject, issue, replies and ticket ID across every page of the
selected view. Enter `#123` to find ticket 123 or use **Search in** to choose a
single field. Internal notes are excluded. Searching for “high” finds that text.
To list high-priority tickets, choose **High** under **Priority**.

Combine filters to narrow the results. Select × to remove a single filter.
Support staff can select any count in the statistics to see the tickets it
includes. This clears the previous search.

## Sign-in through Magic Link

Magic Link Authentication (`auth_magiclink`) is an optional way to verify an email
address before creating a Moodle account and opening Support Desk. Install it
separately, then select **Sign in through Magic Link** under **Support Desk access**.
The option appears as soon as the plugin is installed. Enable Magic Link in Moodle
authentication and permit account creation in both Magic Link and Moodle before
enabling this visitor mode. Settings and contextual help explain missing prerequisites
even when Magic Link is not installed.

Existing accounts keep their authentication method,
and the configured MFA policy still applies. Signing in does not automatically
claim older guest tickets by matching their email address.

## Tickets without login

This feature is an explicit opt-in and is **disabled by default**. In the plugin
settings, configure a Cloudflare Turnstile site key and secret for your Moodle
hostname, then select **Guest ticket without sign-in (Turnstile)** under **Support Desk access**. Keys alone do not
activate it. Share `/local/supportdesk/entry.php` as the support entry.
This flow does not create Moodle accounts.

Visitors provide their name, email, area, subject, issue and priority, with optional file
attachments and pasted screenshots. Turnstile is checked on the server before
saving. Up to five public tickets per IP can be submitted in ten minutes; users
behind the same network share this limit. Logged-in ticket creation is unaffected.
Technical browser data is processed by Cloudflare; ticket content is not sent
for verification. Failed or unavailable verification creates no ticket.

Contacts are initially unverified. A submitted email never links an existing
account automatically. Staff replies are emailed to the submitted contact address,
including the public reply text. This does not verify the address or grant access. Staff
see the contact details and unverified state. Staff/team/fallback notifications
continue normally. Ticket history and attachment downloads require Moodle login.

After submission, use **Sign in and claim ticket** within 24 hours in the same
browser. Sign in through an available Moodle login method with a confirmed
account using the submitted email address, then confirm association. Both the
browser submission proof and matching account email are required. A new account,
if needed, must be created through the site's normal process. Switching browsers,
clearing the session or losing the receipt removes this self-service path.

## Support areas and direct forms

The support-area page lists existing areas. Open a dedicated form to add or edit
an area, its team and its settings. Each area can require sign-in, even when guest
tickets are enabled site-wide.

Copy a direct form link that preselects an area, or a locked link that keeps the
request in that area. Add optional formatted guidance before the issue field and
a confirmation message after a successful submission. Each form shows the texts
for its selected area. Signed-in-only areas and their guidance remain unavailable
in guest forms.

## Full ticket details by email

Each area can opt in to **Email full ticket content and attachments**. Its authorised
support recipients then receive the original request, requester contact details
and attachments. Requester replies include their own saved text and attachments.
One file is attached directly; several files are packaged together as a ZIP.
Internal notes stay out of these emails.

This option is off by default. Moodle notification preferences and attachment
settings still apply. In-app notifications, ordinary requester notifications and
the optional global mailbox copy keep their existing content.

## Support teams and notifications

Under **Support Desk → Support areas → Edit**, select the active Support-role users
who belong to each team. New tickets, requester replies and tickets moved to a
support area notify its active team.

If no active team is configured, notifications go to the ticket's assigned active
staff member. If neither is available, they go to the configured support mailbox.
Configure a fallback mailbox in the plugin settings so unassigned requests still
reach someone. Guest reply emails use this address as Reply-To when configured.
Replies to those emails are not currently imported into tickets; continue in the
ticket system after login and association. This email address does not itself grant access to tickets. The optional **Send all tickets to this address as well** setting is disabled by default. Enable it to send the mailbox a copy of notifications for new tickets, replies and changes of support area. Assignment notifications go only to the new assignee. An empty or invalid address receives no copy. The additional copy is omitted if the same address already receives the native Moodle email for that event, including permitted notification-email overrides. In-app-only notifications do not suppress the copy.

In the conversation, staff can see how Support Desk notified the requester
about each reply. For tickets without a linked account, the email includes the
reply text without attachments. Once the requester links an account, Moodle
sends a notification with ticket details and a link. The reply text stays in the
ticket. Notification preferences determine whether Moodle also emails the notice.

The label records what Support Desk handed over for sending. It cannot confirm
receipt. Older replies have no delivery record. The full email option for support
areas applies only to staff notifications.

When you assign a ticket to another staff member, only the new assignee receives
the assignment notification. It includes the ticket number, subject, priority,
your name and a link to the ticket. Staff can choose Moodle notifications, email
or both under **Ticket assigned to you** in their notification preferences.
Removing an assignment sends no notification.

Users do not receive notifications for their own actions. Team membership controls
notification routing, while the Support role controls ticket access.

## Site settings and display

Administrators can enable or disable Support Desk, select assignable support roles,
configure the support mailbox, and enable voice-message recording (disabled by default). Disabling the plugin prevents access to its
ticket pages and services.

**Support Desk access** defaults to sign-in required. Administrators may enable
guest tickets with Turnstile as an alternative. Standard Moodle sign-in remains
available in both modes.

Entry, submission and confirmation panels use the active theme's login layout.
When Frontpage provides the configured, published login page, these panels reuse
its actual panel design, backgrounds and navigation/footer settings.

Image attachments appear as thumbnails. Open an image to browse all ticket images,
including reply attachments, in a keyboard-accessible lightbox with a thumbnail strip.

Support-area colours can be chosen in their administration form. Ticket dates
follow each user's timezone and language. Information panels use the theme's block
region, or appear below the main content when the theme provides no block region.

## Maintainer and origin

Support Desk is an independently maintained derivative of
[Academic Ticket System](https://github.com/abdelrhman2049/moodle-local_academic_ticket_system).
Original work: © 2025–2026 learn-ix <support@learn-ix.com>; UI credits: Boghdady.
Maintained by Andreas Giesen <andreas@108design.com> (108design).
Original authorship and copyright notices are retained.

## License

**Available free of charge under the terms of the applicable license.**

GNU General Public License version 3 or later. See [LICENSE.md](LICENSE.md) for the full terms.
Third-party assets retain their own licences. The bundled PhotoSwipe 5.4.4 viewer
is MIT licensed; see [its licence](thirdparty/photoswipe/LICENSE).

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

This program comes without warranty; see the GPL for the applicable terms.

## Optional Magic Link sign-in

Magic Link is optional and available free of charge from [GitHub](https://github.com/108design/moodle-auth_magiclink). Standard Moodle sign-in remains available.

The 108design name and logo are subject to the [name and logo notice](TRADEMARKS.md).
