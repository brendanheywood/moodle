<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// Test outgoing mail configuration (hidden, accessed via direct link from the settings page).

// Outgoing mail configuration.
$temp = new admin_settingpage('outgoingmailconfig', new lang_string('outgoingmailconfig', 'admin'));

if (!empty($CFG->noemailever)) {
    $noemaileverwarning = new \core\output\notification(
        get_string('noemaileverwarning', 'admin'),
        \core\output\notification::NOTIFY_ERROR
    );
    $temp->add(new admin_setting_heading('outgoingmaildisabled', '', $OUTPUT->render($noemaileverwarning)));
}

$temp->add(new admin_setting_heading(
    'smtpheading',
    new lang_string('smtp', 'admin'),
    new lang_string('smtpdetail', 'admin')
));

$temp->add(new admin_setting_configtext(
    'smtphosts',
    new lang_string('smtphosts', 'admin'),
    new lang_string('configsmtphosts', 'admin'),
    '',
    PARAM_RAW
));

$options = [
    '' => new lang_string('none', 'admin'),
    'ssl' => 'SSL',
    'tls' => 'TLS',
];

$temp->add(new admin_setting_configselect(
    'smtpsecure',
    new lang_string('smtpsecure', 'admin'),
    new lang_string('configsmtpsecure', 'admin'),
    '',
    $options
));

$authtypeoptions = [
    'LOGIN' => 'LOGIN',
    'PLAIN' => 'PLAIN',
    'NTLM' => 'NTLM',
    'CRAM-MD5' => 'CRAM-MD5',
];

// Get all the issuers.
$issuers = \core\oauth2\api::get_all_issuers();
$enabledissuers = [];
foreach ($issuers as $issuer) {
    // Get the enabled issuer only.
    if ($issuer->get('enabled')) {
        $enabledissuers[] = $issuer;
    }
}

if (count($enabledissuers) > 0) {
    $authtypeoptions['XOAUTH2'] = 'XOAUTH2';
}

$temp->add(new admin_setting_configselect(
    'smtpauthtype',
    new lang_string('smtpauthtype', 'admin'),
    new lang_string('configsmtpauthtype', 'admin'),
    'LOGIN',
    $authtypeoptions
));

if (count($enabledissuers) > 0) {
    $oauth2services = [
        '' => new lang_string('none', 'admin'),
    ];
    foreach ($enabledissuers as $issuer) {
        $oauth2services[$issuer->get('id')] = s($issuer->get('name'));
    }

    $temp->add(new admin_setting_configselect(
        'smtpoauthservice',
        new lang_string('issuer', 'auth_oauth2'),
        new lang_string('configsmtpoauthservice', 'admin'),
        '',
        $oauth2services
    ));
}

$temp->add(new admin_setting_configtext(
    'smtpuser',
    new lang_string('smtpuser', 'admin'),
    new lang_string('configsmtpuser', 'admin'),
    '',
    PARAM_NOTAGS
));

$temp->add(new admin_setting_configpasswordunmask(
    'smtppass',
    new lang_string('smtppass', 'admin'),
    new lang_string('configsmtpuser', 'admin'),
    ''
));

$temp->add(new admin_setting_configtext(
    'smtpmaxbulk',
    new lang_string('smtpmaxbulk', 'admin'),
    new lang_string('configsmtpmaxbulk', 'admin'),
    1,
    PARAM_INT
));

$temp->add(new admin_setting_heading(
    'noreplydomainheading',
    new lang_string('noreplydomain', 'admin'),
    new lang_string('noreplydomaindetail', 'admin')
));

$default = clean_param('noreply@' . get_host_from_url($CFG->wwwroot), PARAM_EMAIL);
if (!$default) {
    $default = null;
}
$temp->add(new admin_setting_configtext(
    'noreplyaddress',
    new lang_string('noreplyaddress', 'admin'),
    new lang_string('confignoreplyaddress', 'admin'),
    $default,
    PARAM_EMAIL
));

$temp->add(new admin_setting_configtextarea(
    'allowedemaildomains',
    new lang_string('allowedemaildomains', 'admin'),
    new lang_string('configallowedemaildomains', 'admin'),
    ''
));

$temp->add(new admin_setting_heading(
    'divertallemailsheading',
    new lang_string('divertallemails', 'admin'),
    new lang_string('divertallemailsdetail', 'admin')
));
$temp->add(new admin_setting_configtext(
    'divertallemailsto',
    new lang_string('divertallemailsto', 'admin'),
    new lang_string('divertallemailsto_desc', 'admin'),
    ''
));
$temp->add(new admin_setting_configtextarea(
    'divertallemailsexcept',
    new lang_string('divertallemailsexcept', 'admin'),
    new lang_string('divertallemailsexcept_desc', 'admin'),
    '',
    PARAM_RAW,
    '50',
    '4'
));

$noreplyaddress = isset($CFG->noreplyaddress) ? $CFG->noreplyaddress : 'noreply@example.com';
$dkimdomain = substr(strrchr($noreplyaddress, "@"), 1);
$dkimselector = empty($CFG->emaildkimselector) ? '[selector]' : $CFG->emaildkimselector;
$pempath = "\$CFG->dataroot/dkim/{$dkimdomain}/{$dkimselector}.private";
$temp->add(new admin_setting_heading(
    'emaildkim',
    new lang_string('emaildkim', 'admin'),
    new lang_string('emaildkiminfo', 'admin', ['path' => $pempath, 'docs' => \get_docs_url('Mail_configuration#DKIM')])
));
$temp->add(new admin_setting_configtext(
    'emaildkimselector',
    new lang_string('emaildkimselector', 'admin'),
    new lang_string('configemaildkimselector', 'admin'),
    '',
    PARAM_FILE
));

$url = new moodle_url('/admin/testoutgoingmailconf.php');
$link = html_writer::link($url, get_string('testoutgoingmailconf', 'admin'));
$temp->add(new admin_setting_heading(
    'testoutgoinmailc',
    new lang_string('testoutgoingmailconf', 'admin'),
    new lang_string('testoutgoingmaildetail', 'admin', $link)
));

$temp->add(new admin_setting_heading(
    'emaildoesnotfit',
    new lang_string('doesnotfit', 'admin'),
    new lang_string('doesnotfitdetail', 'admin')
));

$charsets = get_list_of_charsets();
unset($charsets['UTF-8']);
$options = [
    '0' => 'UTF-8',
];
$options = array_merge($options, $charsets);
$temp->add(new admin_setting_configselect(
    'sitemailcharset',
    new lang_string('sitemailcharset', 'admin'),
    new lang_string('configsitemailcharset', 'admin'),
    '0',
    $options
));

$temp->add(new admin_setting_configcheckbox(
    'allowusermailcharset',
    new lang_string('allowusermailcharset', 'admin'),
    new lang_string('configallowusermailcharset', 'admin'),
    0
));

$temp->add(new admin_setting_configcheckbox(
    'allowattachments',
    new lang_string('allowattachments', 'admin'),
    new lang_string('configallowattachments', 'admin'),
    1
));

$options = [
    'LF' => 'LF',
    'CRLF' => 'CRLF',
];
$temp->add(new admin_setting_configselect(
    'mailnewline',
    new lang_string('mailnewline', 'admin'),
    new lang_string('configmailnewline', 'admin'),
    'LF',
    $options
));

$choices = [
    new lang_string('never', 'admin'),
    new lang_string('always', 'admin'),
    new lang_string('onlynoreply', 'admin'),
];
$temp->add(new admin_setting_configselect(
    'emailfromvia',
    new lang_string('emailfromvia', 'admin'),
    new lang_string('configemailfromvia', 'admin'),
    1,
    $choices
));

$temp->add(new admin_setting_configtext(
    'emailsubjectprefix',
    new lang_string('emailsubjectprefix', 'admin'),
    new lang_string('configemailsubjectprefix', 'admin'),
    '',
    PARAM_RAW
));

$temp->add(new admin_setting_configtextarea(
    'emailheaders',
    new lang_string('emailheaders', 'admin'),
    new lang_string('configemailheaders', 'admin'),
    '',
    PARAM_RAW,
    '50',
    '3'
));

$ADMIN->add($admincategory, $temp);

$ADMIN->add($admincategory, new admin_externalpage(
    'testoutgoingmailconf',
    new lang_string('testoutgoingmailconf', 'admin'),
    new moodle_url('/admin/testoutgoingmailconf.php'),
    'moodle/site:config',
));
