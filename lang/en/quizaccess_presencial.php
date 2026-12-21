<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings for the Presencial quiz access rule.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addapplicators'] = 'Include selected accounts';
$string['addapplicatorsheading'] = 'Add applicators';
$string['addapplicatorsheading_help'] = 'Select eligible accounts to grant an application delegation immediately. No invitation, enrolment or role assignment is required.';
$string['applicationaccessdenied'] = 'You do not currently have access to this application.';
$string['applicationnoclosing'] = 'No closing date';
$string['applicationnoopening'] = 'No opening';
$string['applicationnotstarted'] = 'The quiz availability period has not started. Student data and operational actions are unavailable.';
$string['applicationpanel'] = 'Application panel';
$string['applicationperiod'] = 'Quiz availability: {$a->start} – {$a->end}';
$string['applicationstate'] = 'Delegation state';
$string['applicationstate_current'] = 'Current';
$string['applicationstate_future'] = 'Future';
$string['applicationstate_help'] = 'Indicates how you access the quiz application:

* Current: you have an active application delegation and the quiz availability period has started or the operational queue contains requests within effective student availability.
* Future: you have an application delegation, but the quiz availability period has not started and the operational queue is empty.
* Direct quiz management: your access comes from permission to manage the quiz and does not require an application delegation. Decisions in the Application panel respect effective availability for each student, including individual and group overrides.';
$string['applicationstate_teacher'] = 'Direct quiz management';
$string['applicators'] = 'Eligible accounts';
$string['authorisationvalidity'] = 'Attempt authorisation validity';
$string['authorisationvalidity_desc'] = 'Number of whole minutes an unused attempt authorisation remains valid.';
$string['authorizationperiodend'] = 'Quiz closes';
$string['authorizationperiodinactive'] = 'The quiz is outside its availability period, so this request cannot be decided.';
$string['authorizationperiodstart'] = 'Quiz opens';
$string['backtoquiz'] = 'Return to the quiz';
$string['currentapplicators'] = 'Current application team';
$string['currentpreauthorizations'] = 'Current preauthorizations';
$string['delegationincluded'] = 'Application delegation included.';
$string['delegationlocktimeout'] = 'Another application team update is in progress. Please try again.';
$string['delegationnotfound'] = 'The selected application delegation does not belong to this quiz.';
$string['delegationorigin'] = 'Origin';
$string['delegationorigin_direct'] = 'Direct inclusion';
$string['delegationorigin_invite'] = 'Invitation';
$string['delegationorigin_unknown'] = 'Unknown';
$string['delegationperiodclosed'] = 'The quiz is closed for invitation acceptance.';
$string['delegationrevoked'] = 'Application delegation revoked.';
$string['eligiblestudents'] = 'Eligible students';
$string['enable'] = 'Enable in-person release';
$string['enable_help'] = 'In-person release applies during the availability period configured in the quiz itself.';
$string['eventconfigurationupdated'] = 'In-person release configuration updated';
$string['eventdelegationcreated'] = 'Application delegation created';
$string['eventdelegationidempotent'] = 'Application delegation included again';
$string['eventdelegationupdated'] = 'Application delegation updated';
$string['eventinvitationinvalid'] = 'Invalid invitation use';
$string['eventinvitationlinkretrieved'] = 'Invitation link retrieved';
$string['eventinvitationupdated'] = 'Invitation updated';
$string['eventpreauthorizationgranted'] = 'Preauthorization granted';
$string['eventpreauthorizationgranteddesc'] = 'User {$a->actorid} granted preauthorization {$a->id} to student {$a->studentid}.';
$string['eventpreauthorizationrevoked'] = 'Preauthorization revoked';
$string['eventpreauthorizationrevokeddesc'] = 'User {$a->actorid} revoked preauthorization {$a->id} for student {$a->studentid}.';
$string['eventqrauthorized'] = 'QR authorization used';
$string['eventqrauthorizeddesc'] = 'User {$a->actorid} authorized request {$a->requestid} for user {$a->studentid} using a QR code.';
$string['eventqrinvalid'] = 'Invalid QR authorization';
$string['eventrequestauthorized'] = 'Attempt release request authorized';
$string['eventrequestauthorizeddesc'] = 'Release request {$a->requestid} for student {$a->studentid} was authorized ' .
    'by user {$a->actorid}.';
$string['eventrequestconsumed'] = 'Attempt release authorization consumed';
$string['eventrequestconsumeddesc'] = 'Release request {$a->requestid} for student {$a->studentid} was consumed ' .
    'by attempt {$a->attemptnumber}.';
$string['eventrequestcreated'] = 'Attempt release request created';
$string['eventrequestcreateddesc'] = 'Release request {$a->requestid} was created for student {$a->studentid}.';
$string['eventrequestexpired'] = 'Attempt release request or authorization expired';
$string['eventrequestexpireddesc'] = 'Release request {$a->requestid} or its unused authorization for student ' .
    '{$a->studentid} expired.';
$string['eventrequestrejected'] = 'Release request rejected';
$string['eventrequestrejecteddesc'] = 'Operator {$a->actorid} rejected request {$a->requestid} for student {$a->studentid}.';
$string['eventrequeststarting'] = 'Authorized attempt creation started';
$string['eventrequeststartingdesc'] = 'Release request {$a->requestid} for student {$a->studentid} began ' .
    'creating attempt {$a->attemptnumber}.';
$string['grantpreauthorization'] = 'Preauthorize selected students';
$string['ineligiblestudent'] = 'Only users who can attempt this quiz can be preauthorized.';
$string['ineligibleuser'] = 'One or more selected accounts cannot receive an application delegation.';
$string['invitationaccept'] = 'Accept invitation';
$string['invitationacceptbutton'] = 'Accept invitation';
$string['invitationaccepted'] = 'You are now part of the application team.';
$string['invitationacceptintro'] = 'Accept this invitation to become an applicator for this quiz.';
$string['invitationalreadyaccepted'] = 'You already have a current application delegation.';
$string['invitationcopied'] = 'Invitation link copied.';
$string['invitationcopy'] = 'Copy invitation link';
$string['invitationcopylegacy'] = 'This invitation was created before link recovery was available. Regenerate it to enable copying; the previous link will stop working.';
$string['invitationcopyunavailable'] = 'The invitation link cannot be copied. Ask the site administrator for help, or regenerate the invitation to replace the old link.';
$string['invitationcourse'] = 'Course';
$string['invitationdisable'] = 'Disable invitation';
$string['invitationdisabled'] = 'Invitation disabled.';
$string['invitationexpiredat'] = 'The invitation expired on {$a}';
$string['invitationexpires'] = 'Invitation expires: {$a}';
$string['invitationgenerate'] = 'Generate invitation';
$string['invitationgenerated'] = 'Invitation generated';
$string['invitationinvalid'] = 'This invitation is invalid or no longer available.';
$string['invitationlink'] = 'Invitation link';
$string['invitationlinkwarning'] = 'Regenerating the invitation invalidates the previous link.';
$string['invitationperiod'] = 'Quiz availability';
$string['invitationquiz'] = 'Quiz';
$string['invitationregenerate'] = 'Regenerate invitation';
$string['invitationreturn'] = 'Return to invitation management';
$string['invitationstale'] = 'This invitation has changed. Reload the page before trying again.';
$string['invitationstate_active'] = 'The invitation is active.';
$string['invitationstate_disabled'] = 'The invitation is disabled.';
$string['invitationstate_expired'] = 'The invitation has expired.';
$string['invitationstate_none'] = 'No invitation has been generated.';
$string['invitationteacher'] = 'Invitation created by';
$string['invitationunavailable'] = 'Enable in-person release and ensure the quiz has not closed before generating an invitation.';
$string['inviteapplicatorsheading'] = 'Invite applicators';
$string['inviteapplicatorsheading_help'] = 'Generate a link for an eligible account to sign in and accept the invitation. The active link can be copied again.';
$string['manageapplicators'] = 'Manage application team';
$string['myapplications'] = 'My applications';
$string['noaccountselected'] = 'No account selected.';
$string['noapplications'] = 'There are no current or future applications available to you.';
$string['openapplication'] = 'Open application';
$string['operationalqueue'] = 'Operational queue';
$string['pendingrequests'] = 'Pending requests';
$string['pluginname'] = 'In-person release';
$string['preauthorizationgranted'] = 'Preauthorization granted.';
$string['preauthorizationnotfound'] = 'Preauthorization not found in this quiz.';
$string['preauthorizationrevoked'] = 'Preauthorization revoked.';
$string['preauthorizeddescription'] = 'You are preauthorized to start attempts without in-person release. Other quiz checks still apply.';
$string['preauthorizedstudents'] = 'Preauthorized students';
$string['privacy:exportpath:delegation'] = 'Application delegation';
$string['privacy:exportpath:preauthorization'] = 'Preauthorizations';
$string['privacy:exportpath:request'] = 'Release request';
$string['privacy:metadata'] = 'The In-person release quiz access rule stores application delegations, invitation lifecycle data, and student release requests.';
$string['privacy:metadata:delegation'] = 'Application delegation records for a quiz.';
$string['privacy:metadata:delegation:origin'] = 'The source that created the delegation.';
$string['privacy:metadata:delegation:quizid'] = 'The quiz receiving the delegation.';
$string['privacy:metadata:delegation:revokedby'] = 'The account that revoked the delegation.';
$string['privacy:metadata:delegation:timecreated'] = 'The time the delegation was created.';
$string['privacy:metadata:delegation:timemodified'] = 'The time the delegation was last changed.';
$string['privacy:metadata:delegation:timerevoked'] = 'The time the delegation was revoked.';
$string['privacy:metadata:delegation:userid'] = 'The account receiving the delegation.';
$string['privacy:metadata:invite'] = 'Information about the current invitation generated by a quiz manager.';
$string['privacy:metadata:invite:createdby'] = 'The ID of the user who generated the invitation.';
$string['privacy:metadata:invite:generation'] = 'The generation of the invitation.';
$string['privacy:metadata:invite:quizid'] = 'The quiz associated with the invitation.';
$string['privacy:metadata:invite:state'] = 'The operational state of the invitation.';
$string['privacy:metadata:invite:timecreated'] = 'When the invitation was generated.';
$string['privacy:metadata:invite:timeexpires'] = 'The latest time at which the invitation can be used.';
$string['privacy:metadata:invite:timemodified'] = 'When the invitation was last changed.';
$string['privacy:metadata:invite:tokenencrypted'] = 'The encrypted invitation token.';
$string['privacy:metadata:invite:tokenhash'] = 'A one-way hash of the invitation token.';
$string['privacy:metadata:log'] = 'In-person release actions, including user identifiers and rejection reasons, are recorded in Moodle logs for auditing.';
$string['privacy:metadata:preauthorization'] = 'Individual student preauthorizations and the managers who granted or revoked them.';
$string['privacy:metadata:preauthorization:createdby'] = 'Manager who granted preauthorization.';
$string['privacy:metadata:preauthorization:quizid'] = 'Quiz identifier.';
$string['privacy:metadata:preauthorization:revokedby'] = 'Manager who revoked preauthorization.';
$string['privacy:metadata:preauthorization:timecreated'] = 'Grant creation time.';
$string['privacy:metadata:preauthorization:timemodified'] = 'Last modification time.';
$string['privacy:metadata:preauthorization:timerevoked'] = 'Revocation time.';
$string['privacy:metadata:preauthorization:userid'] = 'Preauthorized student.';
$string['privacy:metadata:request'] = 'A release request links a student to a quiz and a numbered attempt, with its current state and timestamps.';
$string['privacy:metadata:request:active'] = 'Whether the request is the active request for the attempt.';
$string['privacy:metadata:request:attemptnumber'] = 'The next quiz attempt number covered by this request.';
$string['privacy:metadata:request:expiresat'] = 'The absolute expiry time for the pending request or unused authorization.';
$string['privacy:metadata:request:preauthorizationid'] = 'The preauthorization used to authorize this request.';
$string['privacy:metadata:request:qrexpiresat'] = 'The expiry time of the temporary QR token.';
$string['privacy:metadata:request:qrtokenhash'] = 'A one-way hash of the temporary QR token.';
$string['privacy:metadata:request:quizid'] = 'The quiz associated with this request.';
$string['privacy:metadata:request:rejectionreason'] = 'The complete explanation of the current rejection.';
$string['privacy:metadata:request:state'] = 'The current state of this request.';
$string['privacy:metadata:request:timecreated'] = 'The time this request was created.';
$string['privacy:metadata:request:timemodified'] = 'The time this request last changed state.';
$string['privacy:metadata:request:userid'] = 'The student who created this request.';
$string['qrinvalid'] = 'This QR code is invalid or has expired.';
$string['qrsuccess'] = 'The request was authorized.';
$string['qrtitle'] = 'Authorize request';
$string['qrwaiting'] = 'Present this QR code to the teacher or applicator.';
$string['queueactions'] = 'Decisions';
$string['queueauthorize'] = 'Authorize';
$string['queueempty'] = 'There are no actionable requests.';
$string['queuereject'] = 'Reject';
$string['queuerejectconfirm'] = 'Confirm rejection';
$string['queuerequested'] = 'Requested at';
$string['queuestateauthorized'] = 'Authorized';
$string['queuestatepending'] = 'Pending';
$string['queuestaterejected'] = 'Rejected';
$string['queuestatus'] = 'Status';
$string['queuestudent'] = 'Student';
$string['rejectionjustificationrequired'] = 'Require a rejection justification';
$string['rejectionjustificationrequired_desc'] = 'Require a justification when a release request is rejected.';
$string['rejectionreason'] = 'Rejection reason';
$string['rejectionreasonrequired'] = 'Enter a reason for rejecting this request.';
$string['requestattemptalreadyexists'] = 'An attempt has already been created for this request. ' .
    'Return to the quiz to resume it.';
$string['requestauthorized'] = 'Your request was authorized. Continue to start your attempt.';
$string['requestconnectionerror'] = 'Unable to update your release request. The connection to the server is unavailable. This page will keep trying to reconnect automatically.';
$string['requestconsumed'] = 'This authorization has already been used. Return to the quiz to continue your attempt.';
$string['requestdescription'] = 'Starting a new attempt requires in-person release. Your request will appear on a ' .
    'waiting page and update automatically.';
$string['requestexpired'] = 'This request or its unused authorization has expired. Return to the quiz and start a ' .
    'new request.';
$string['requestnotfound'] = 'The release request was not found.';
$string['requestnotrevisable'] = 'This request can no longer be revised. Refresh the queue.';
$string['requestpending'] = 'Your release request is pending. Keep this page open while the status updates ' .
    'automatically.';
$string['requestpolling'] = 'This page checks for an update automatically every five seconds.';
$string['requestrejected'] = 'Rejected. You can return to the quiz and request release again.';
$string['requeststartattempt'] = 'Start attempt';
$string['requeststarting'] = 'Your attempt is being started. Keep this page open while it finishes loading.';
$string['requestupdateerror'] = 'Unable to update your release request. Return to the quiz to check its status.';
$string['requestvalidity'] = 'Release request validity';
$string['requestvalidity_desc'] = 'Number of whole minutes a pending release request remains valid.';
$string['requestwaittitle'] = 'Waiting for in-person release';
$string['revokeapplicator'] = 'Revoke';
$string['revokepreauthorization'] = 'Revoke preauthorization for {$a}';
$string['ruleisdisabled'] = 'In-person release is not enabled for this quiz.';
$string['taskexpireinvitations'] = 'Expire invitations';
$string['taskexpirerequests'] = 'Expire due release requests and unused authorizations';
