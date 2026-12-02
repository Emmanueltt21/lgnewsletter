<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Newsletter_model extends CI_Model
{

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->library('email');
    }

    // Admin authentication methods
    public function verify_admin_credentials($username, $password)
    {
        $admin = $this->db->get_where('admin_users', [
            'username' => $username,
            'status' => 'active'
        ])->row();

        if ($admin && password_verify($password, $admin->password)) {
            return $admin;
        }

        return false;
    }

    public function update_last_login($admin_id)
    {
        $this->db->where('id', $admin_id);
        $this->db->update('admin_users', ['last_login' => date('Y-m-d H:i:s')]);
    }

    // Dashboard statistics
    public function get_dashboard_stats()
    {
        $stats = [];

        // Total subscribers
        $stats['total_subscribers'] = $this->db->count_all('newsletter_subscribers');

        // Confirmed subscribers
        $stats['confirmed_subscribers'] = $this->db->where('status', 'confirmed')
            ->count_all_results('newsletter_subscribers');

        // Pending confirmations
        $stats['pending_confirmations'] = $this->db->where('status', 'pending')
            ->count_all_results('newsletter_subscribers');

        // Sent newsletters
        $stats['sent_newsletters'] = $this->db->where('status', 'sent')
            ->count_all_results('newsletters');

        // Recent subscriptions (last 30 days)
        $stats['recent_subscriptions'] = $this->db->where('subscribed_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))
            ->count_all_results('newsletter_subscribers');

        return $stats;
    }

    // Subscriber methods
    public function get_subscribers($filter = 'all', $limit = null, $offset = 0)
    {
        $this->db->select('*');
        $this->db->from('newsletter_subscribers');

        if ($filter !== 'all') {
            $this->db->where('status', $filter);
        }

        $this->db->order_by('subscribed_at', 'DESC');

        if ($limit) {
            $this->db->limit($limit, $offset);
        }

        return $this->db->get()->result();
    }

    public function get_subscribers_by_filter($search = null, $status = 'all', $date_range = 'all')
    {
        $this->db->select('id, first_name, last_name, email, status, subscribed_at, confirmed_at, 
                          CONCAT(first_name, " ", last_name) as name, 
                          subscribed_at as created_at');
        $this->db->from('newsletter_subscribers');

        // Apply search filter
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('first_name', $search);
            $this->db->or_like('last_name', $search);
            $this->db->or_like('email', $search);
            $this->db->group_end();
        }

        // Apply status filter
        if ($status !== 'all') {
            $this->db->where('status', $status);
        }

        // Apply date range filter
        if ($date_range !== 'all') {
            switch ($date_range) {
                case 'today':
                    $this->db->where('DATE(subscribed_at)', date('Y-m-d'));
                    break;
                case 'week':
                    $this->db->where('subscribed_at >=', date('Y-m-d H:i:s', strtotime('-7 days')));
                    break;
                case 'month':
                    $this->db->where('subscribed_at >=', date('Y-m-d H:i:s', strtotime('-30 days')));
                    break;
                case 'year':
                    $this->db->where('subscribed_at >=', date('Y-m-d H:i:s', strtotime('-1 year')));
                    break;
            }
        }

        $this->db->order_by('subscribed_at', 'DESC');

        return $this->db->get()->result();
    }

    public function get_subscriber_stats()
    {
        $stats = [];

        $total = $this->db->count_all('newsletter_subscribers');
        $confirmed = $this->db->where('status', 'confirmed')->count_all_results('newsletter_subscribers');
        $pending = $this->db->where('status', 'pending')->count_all_results('newsletter_subscribers');
        $unsubscribed = $this->db->where('status', 'unsubscribed')->count_all_results('newsletter_subscribers');

        $stats['total'] = $total;
        $stats['all'] = $total;
        $stats['total_subscribers'] = $total;

        $stats['confirmed'] = $confirmed;
        $stats['confirmed_subscribers'] = $confirmed;

        $stats['pending'] = $pending;
        $stats['pending_confirmations'] = $pending;

        $stats['unsubscribed'] = $unsubscribed;
        $stats['unsubscribed_subscribers'] = $unsubscribed;

        return $stats;
    }

    public function get_subscriber_by_id($id)
    {
        return $this->db->get_where('newsletter_subscribers', ['id' => $id])->row();
    }

    public function get_confirmed_subscribers()
    {
        return $this->db->get_where('newsletter_subscribers', ['status' => 'confirmed'])->result();
    }

    // Find subscriber by email
    public function get_subscriber_by_email($email)
    {
        return $this->db->get_where('newsletter_subscribers', ['email' => $email])->row();
    }

    // Add new subscriber as confirmed, or confirm existing one
    public function add_subscriber_confirmed($first_name, $last_name, $email, $ip_address = null, $user_agent = null)
    {
        $existing = $this->get_subscriber_by_email($email);
        $now = date('Y-m-d H:i:s');

        if ($existing) {
            $data = [
                'first_name' => $first_name,
                'last_name' => $last_name,
                'status' => 'confirmed',
                'confirmed_at' => $now,
                'unsubscribed_at' => null
            ];
            if ($ip_address) {
                $data['ip_address'] = $ip_address;
            }
            if ($user_agent) {
                $data['user_agent'] = $user_agent;
            }

            $this->db->where('id', $existing->id);
            return $this->db->update('newsletter_subscribers', $data);
        } else {
            $insert = [
                'first_name' => $first_name,
                'last_name' => $last_name,
                'email' => $email,
                'status' => 'confirmed',
                'confirmation_token' => null,
                'subscribed_at' => $now,
                'confirmed_at' => $now,
                'unsubscribed_at' => null,
                'ip_address' => $ip_address,
                'user_agent' => $user_agent
            ];
            $this->db->insert('newsletter_subscribers', $insert);
            return $this->db->insert_id();
        }
    }

    public function get_recent_subscribers($limit = 5)
    {
        $this->db->select('first_name, last_name, email, status, subscribed_at');
        $this->db->from('newsletter_subscribers');
        $this->db->order_by('subscribed_at', 'DESC');
        $this->db->limit($limit);

        return $this->db->get()->result();
    }

    public function delete_subscriber($id)
    {
        $this->db->trans_start();

        // Delete from email history first (foreign key constraint)
        $this->db->delete('email_history', ['subscriber_id' => $id]);

        // Delete subscriber
        $this->db->delete('newsletter_subscribers', ['id' => $id]);

        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    public function get_all_subscribers_for_export()
    {
        $this->db->select('first_name, last_name, email, status, subscribed_at, confirmed_at');
        $this->db->from('newsletter_subscribers');
        $this->db->order_by('subscribed_at', 'DESC');

        return $this->db->get()->result();
    }

    // Newsletter methods
    public function get_newsletters($limit = null, $offset = 0)
    {
        $this->db->select('n.*, au.username as created_by_username');
        $this->db->from('newsletters n');
        $this->db->join('admin_users au', 'n.created_by = au.id', 'left');
        $this->db->order_by('n.id', 'DESC');

        if ($limit) {
            $this->db->limit($limit, $offset);
        }

        return $this->db->get()->result();
    }

    public function get_newsletter_by_id($id)
    {
        return $this->db->get_where('newsletters', ['id' => $id])->row();
    }

    public function get_recent_newsletters($limit = 5)
    {
        $this->db->select('subject, status, recipients_count, created_at, sent_at');
        $this->db->from('newsletters');
        $this->db->order_by('created_at', 'DESC');
        $this->db->limit($limit);

        return $this->db->get()->result();
    }

    public function create_newsletter($data)
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert('newsletters', $data);
        return $this->db->insert_id();
    }

    public function update_newsletter($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('newsletters', $data);
    }

    public function delete_newsletter($id)
    {
        $this->db->trans_start();

        // Delete from email history first (foreign key constraint)
        $this->db->delete('email_history', ['newsletter_id' => $id]);

        // Delete newsletter
        $this->db->delete('newsletters', ['id' => $id]);

        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    // Admin helper: resolve admin_users.id by email
    public function get_admin_id_by_email($email)
    {
        if (empty($email)) {
            return null;
        }
        $admin = $this->db->select('id')->get_where('admin_users', ['email' => $email])->row();
        return $admin ? (int) $admin->id : null;
    }

    // Admin helper: get a default active admin id (fallback)
    public function get_default_admin_id()
    {
        // Prefer super_admins, otherwise any active admin
        $admin = $this->db
            ->select('id')
            ->where('status', 'active')
            ->where('role', 'super_admin')
            ->order_by('id', 'ASC')
            ->get('admin_users')
            ->row();
        if ($admin) {
            return (int) $admin->id;
        }
        $admin = $this->db
            ->select('id')
            ->where('status', 'active')
            ->order_by('id', 'ASC')
            ->get('admin_users')
            ->row();
        return $admin ? (int) $admin->id : null;
    }

    public function get_newsletter_stats()
    {
        $stats = new stdClass();

        // Total newsletters
        $stats->total_newsletters = $this->db->count_all('newsletters');

        // Draft newsletters
        $this->db->where('status', 'draft');
        $stats->draft_newsletters = $this->db->count_all_results('newsletters');

        // Sent newsletters
        $this->db->where('status', 'sent');
        $stats->sent_newsletters = $this->db->count_all_results('newsletters');

        // Recent newsletters (last 30 days)
        $this->db->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')));
        $stats->recent_newsletters = $this->db->count_all_results('newsletters');

        return $stats;
    }

    public function get_all_newsletters_for_export()
    {
        $this->db->select('subject, status, recipients_count, created_at, sent_at');
        $this->db->order_by('created_at', 'DESC');
        return $this->db->get('newsletters')->result();
    }

    // Email methods
    public function send_newsletter_email($newsletter, $subscriber)
    {
        try {
            $settings = $this->get_email_settings();

            // Configure email
            $config = [
                'protocol' => 'smtp',
                'smtp_host' => $settings['smtp_host'],
                'smtp_port' => $settings['smtp_port'],
                'smtp_user' => $settings['smtp_username'],
                'smtp_pass' => $settings['smtp_password'],
                'smtp_crypto' => $settings['smtp_encryption'],
                'mailtype' => 'html',
                'charset' => 'utf-8',
                'newline' => "\r\n",
                'wordwrap' => false,   // Disable — wordwrap breaks long image URLs in HTML
                'wrapchars' => 0
            ];

            $this->email->clear(true);
            $this->email->initialize($config);

            // Prepare email content
            $email_content = $this->prepare_newsletter_content($newsletter, $subscriber, $settings);

            // Normalize content images to public URLs
            $this->normalize_images_in_content($email_content);

            // DEBUG: log final email content to check image URLs
            $debug_file = FCPATH . 'uploads/email_debug.html';
            file_put_contents($debug_file, $email_content);

            // Fallback to settings sender details if newsletter lacks them
            $from_email = (!empty($newsletter->sender_email) && filter_var($newsletter->sender_email, FILTER_VALIDATE_EMAIL))
                ? $newsletter->sender_email
                : (isset($settings['sender_email']) ? $settings['sender_email'] : null);
            $from_name = !empty($newsletter->sender_name)
                ? $newsletter->sender_name
                : (isset($settings['sender_name']) ? $settings['sender_name'] : '');
            $reply_to = (!empty($settings['reply_to']) && filter_var($settings['reply_to'], FILTER_VALIDATE_EMAIL))
                ? $settings['reply_to']
                : $from_email;
            $unsubscribe_url = $this->build_unsubscribe_url($subscriber);

            $this->email->from($from_email, $from_name);
            if (!empty($reply_to)) {
                $this->email->reply_to($reply_to, $from_name);
            }
            $this->email->to($subscriber->email);
            $this->email->subject($newsletter->subject);
            $this->email->set_header('List-Unsubscribe', '<' . $unsubscribe_url . '>');
            $this->email->set_header('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            $this->email->message($email_content);
            $this->email->set_alt_message($this->html_to_plain_text($email_content));

            $result = $this->email->send();

            // Log email history
            $this->log_email_history(
                $subscriber->id,
                $subscriber->email,
                $subscriber->first_name . ' ' . $subscriber->last_name,
                $newsletter->subject,
                'newsletter',
                $newsletter->id,
                $result ? 'sent' : 'failed',
                $result ? null : $this->email->print_debugger()
            );

            return $result;

        } catch (Exception $e) {
            error_log("Newsletter email error: " . $e->getMessage());

            // Log failed email
            $this->log_email_history(
                $subscriber->id,
                $subscriber->email,
                $subscriber->first_name . ' ' . $subscriber->last_name,
                $newsletter->subject,
                'newsletter',
                $newsletter->id,
                'failed',
                $e->getMessage()
            );

            return false;
        }
    }

    public function resend_confirmation_email($subscriber)
    {
        try {
            $settings = $this->get_email_settings();

            // Generate new confirmation token
            $confirmation_token = bin2hex(random_bytes(32));

            // Update subscriber with new token
            $this->db->where('id', $subscriber->id);
            $this->db->update('newsletter_subscribers', ['confirmation_token' => $confirmation_token]);

            // Configure email
            $config = [
                'protocol' => 'smtp',
                'smtp_host' => $settings['smtp_host'],
                'smtp_port' => $settings['smtp_port'],
                'smtp_user' => $settings['smtp_username'],
                'smtp_pass' => $settings['smtp_password'],
                'smtp_crypto' => $settings['smtp_encryption'],
                'mailtype' => 'html',
                'charset' => 'utf-8',
                'newline' => "\r\n"
            ];

            $this->email->clear(true);
            $this->email->initialize($config);

            // Email content
            $confirmation_url = base_url() . "confirm_subscription.php?token=" . $confirmation_token;

            $message = $this->get_confirmation_email_template(
                $subscriber->first_name,
                $confirmation_url,
                $settings['email_signature'],
                null,
                isset($settings['site_url']) ? $settings['site_url'] : null
            );

            $reply_to = (!empty($settings['reply_to']) && filter_var($settings['reply_to'], FILTER_VALIDATE_EMAIL))
                ? $settings['reply_to']
                : $settings['sender_email'];

            $this->email->from($settings['sender_email'], $settings['sender_name']);
            if (!empty($reply_to)) {
                $this->email->reply_to($reply_to, $settings['sender_name']);
            }
            $this->email->to($subscriber->email);
            $this->email->subject($settings['confirmation_subject']);
            $this->email->message($message);
            $this->email->set_alt_message($this->html_to_plain_text($message));

            $result = $this->email->send();

            // Log email history
            $this->log_email_history(
                $subscriber->id,
                $subscriber->email,
                $subscriber->first_name . ' ' . $subscriber->last_name,
                $settings['confirmation_subject'],
                'confirmation',
                null,
                $result ? 'sent' : 'failed',
                $result ? null : $this->email->print_debugger()
            );

            return $result;

        } catch (Exception $e) {
            error_log("Confirmation email error: " . $e->getMessage());
            return false;
        }
    }

    // Email history methods
    public function get_email_history($filters = [], $limit = 500, $offset = 0)
    {
        if (is_numeric($filters)) {
            $limit = $filters;
            $filters = [];
        }

        $this->db->select('eh.*, ns.first_name, ns.last_name, n.subject as newsletter_subject');
        $this->db->from('email_history eh');
        $this->db->join('newsletter_subscribers ns', 'eh.subscriber_id = ns.id', 'left');
        $this->db->join('newsletters n', 'eh.newsletter_id = n.id', 'left');

        if (!empty($filters['search'])) {
            $this->db->group_start();
            $this->db->like('eh.recipient_email', $filters['search']);
            $this->db->or_like('eh.recipient_name', $filters['search']);
            $this->db->or_like('eh.subject', $filters['search']);
            $this->db->or_like('n.subject', $filters['search']);
            $this->db->group_end();
        }

        if (!empty($filters['status'])) {
            $this->db->where('eh.status', $filters['status']);
        }

        if (!empty($filters['date_from'])) {
            $this->db->where('eh.created_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (!empty($filters['date_to'])) {
            $this->db->where('eh.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        $this->db->order_by('eh.id', 'DESC');
        if ($limit) {
            $this->db->limit($limit, $offset);
        }

        return $this->db->get()->result();
    }

    public function get_email_history_by_id($id)
    {
        return $this->db->get_where('email_history', ['id' => $id])->row();
    }

    public function delete_email_log($id)
    {
        return $this->db->delete('email_history', ['id' => $id]);
    }

    public function clear_email_history()
    {
        return $this->db->empty_table('email_history');
    }

    public function update_email_history($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('email_history', $data);
    }

    public function log_email_history($subscriber_id, $recipient_email, $recipient_name, $subject, $email_type, $newsletter_id = null, $status = 'sent', $error_message = null)
    {
        $data = [
            'recipient_email' => $recipient_email,
            'recipient_name' => $recipient_name,
            'subject' => $subject,
            'email_type' => $email_type,
            'newsletter_id' => $newsletter_id,
            'subscriber_id' => $subscriber_id,
            'status' => $status,
            'sent_at' => ($status === 'sent') ? date('Y-m-d H:i:s') : null,
            'error_message' => $error_message,
            'created_at' => date('Y-m-d H:i:s')
        ];

        return $this->db->insert('email_history', $data);
    }

    // Settings methods
    public function get_email_settings()
    {
        $settings_query = $this->db->get('newsletter_settings');
        $settings_raw = $settings_query->result_array();

        $settings = [];
        foreach ($settings_raw as $setting) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }

        return $settings;
    }

    public function get_all_settings()
    {
        $settings_raw = $this->db->get('newsletter_settings')->result();

        $settings = [];
        foreach ($settings_raw as $setting) {
            $settings[$setting->setting_key] = $setting->setting_value;
        }

        return $settings;
    }

    public function get_setting($key)
    {
        $setting = $this->db->get_where('newsletter_settings', ['setting_key' => $key])->row();
        return $setting ? $setting->setting_value : null;
    }

    public function update_setting($key, $value)
    {
        $this->db->where('setting_key', $key);
        return $this->db->update('newsletter_settings', [
            'setting_value' => $value,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
    }

    // Helper methods
    public function delete_subscribers($subscriber_ids)
    {
        if (empty($subscriber_ids) || !is_array($subscriber_ids)) {
            return false;
        }

        $this->db->trans_start();

        // Delete from email history first (foreign key constraint)
        $this->db->where_in('subscriber_id', $subscriber_ids);
        $this->db->delete('email_history');

        // Delete subscribers
        $this->db->where_in('id', $subscriber_ids);
        $this->db->delete('newsletter_subscribers');

        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    public function resend_confirmation_emails($subscriber_ids)
    {
        if (empty($subscriber_ids) || !is_array($subscriber_ids)) {
            return false;
        }

        $success_count = 0;

        foreach ($subscriber_ids as $id) {
            $subscriber = $this->get_subscriber_by_id($id);

            if ($subscriber && $subscriber->status === 'pending') {
                if ($this->resend_confirmation_email($subscriber)) {
                    $success_count++;
                }
            }
        }

        return $success_count > 0;
    }

    private function build_unsubscribe_url($subscriber)
    {
        $base = 'https://newsletter.lighthouseglobalmissions.org/';
        if (function_exists('base_url')) {
            $configured_base = base_url();
            if (!empty($configured_base) && strpos($configured_base, 'localhost') === false && strpos($configured_base, '127.0.0.1') === false) {
                $base = rtrim($configured_base, '/') . '/';
            }
        }

        $url = $base . 'unsubscribe.php?email=' . urlencode($subscriber->email);
        if (!empty($subscriber->confirmation_token)) {
            $url .= '&token=' . urlencode($subscriber->confirmation_token);
        }
        return $url;
    }

    private function html_to_plain_text($html)
    {
        // Strip style and script blocks before converting tags to newlines
        $text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $html);
        $text = preg_replace('#<(br|hr)\s*/?>#i', "\n", $text);
        $text = preg_replace('#</(p|div|tr|li|h[1-6])>#i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n[ \t]+/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }

    private function prepare_newsletter_content($newsletter, $subscriber, $settings, $logo_cid = null)
    {
        $content = $newsletter->content;

        // Replace placeholders
        $content = str_replace('[FIRST_NAME]', $subscriber->first_name, $content);
        $content = str_replace('[LAST_NAME]', $subscriber->last_name, $content);
        $content = str_replace('[EMAIL]', $subscriber->email, $content);
        $content = str_replace('{{first_name}}', $subscriber->first_name, $content);
        $content = str_replace('{{last_name}}', $subscriber->last_name, $content);

        // Unsubscribe link is handled in the footer and List-Unsubscribe header
        $unsubscribe_url = $this->build_unsubscribe_url($subscriber);

        $site_url = isset($settings['site_url']) ? $settings['site_url'] : null;

        // Wrap in email template
        $email_template = $this->get_newsletter_email_template($content, $settings['email_signature'], $logo_cid, $site_url, $unsubscribe_url);

        return $email_template;
    }

    private function get_newsletter_email_template($content, $signature, $logo_cid = null, $site_url = null, $unsubscribe_url = null)
    {
        $base = $site_url ? rtrim($site_url, '/') . '/' : base_url();
        $logo_src = 'https://newsletter.lighthouseglobalmissions.org/assets/images/newsletter_logo_90.png';
        if (empty($unsubscribe_url)) {
            $unsubscribe_url = $base . "unsubscribe.php";
        }
        $settings = $this->get_email_settings();
        $reply_to = isset($settings['reply_to']) && !empty($settings['reply_to']) ? $settings['reply_to'] : (isset($settings['sender_email']) ? $settings['sender_email'] : '');

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f3f5f8; }
                .wrapper { width: 100%; background-color: #f3f5f8; padding: 30px 0; }
                .container { max-width: 600px; margin: 0 auto; background-color: transparent; }
                .header { background: linear-gradient(135deg, #1da2f0 0%, #203550  100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #ffffff; padding: 30px; border-left: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; }
                .content img { max-width: 100% !important; height: auto !important; }
                .signature { margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb; }
                .footer { background-color: #1f3550; color: #ffffff; border-radius: 0 0 10px 10px; overflow: hidden; }
            </style>
        </head>
        <body>
            <div class='wrapper'>
                <div class='container'>
                <div class='header'>
                    <img src='" . $logo_src . "' alt='Lighthouse Global Missions' style='max-height: 90px; width: auto; display: block; margin: 0 auto 10px;'>
                    <h1> Lighthouse Global Missions</h1>
                    
                    <p> Taking Christ’s light to the nations </p>
                   
                </div>
                <div class='content'>
                    {$content}
                    <div class='signature'>
                        <p>" . nl2br(htmlspecialchars($signature)) . "</p>
                    </div>
                </div>
                <div class='footer'>
                  <table width='100%' cellpadding='0' cellspacing='0' border='0' style='background-color:#1f3550; font-family:Arial, Helvetica, sans-serif;'>
                    
                     <tr>
                       <td align='center' style='padding:20px 0; background-color:#3c567c; color:#ffffff; font-size:14px; letter-spacing:1px;'>
                         <a href='" . rtrim($base, '/') . "' style='color:#ffffff; text-decoration:none; margin:0 30px;'>ABOUT</a>
                         <a href='" . rtrim($base, '/') . "' style='color:#ffffff; text-decoration:none; margin:0 30px;'>EVENTS</a>
                       </td>
                     </tr>
              
                     <tr>
                       <td align='center' style='padding:25px 0;'>
                         
                         <div style='text-align:center;'>
                           <div style='display:inline-block; vertical-align:middle; margin:10px 15px;'>
                               <a href='https://paypal.me/LGmissions?country.x=DE&locale.x=en_US'
                                  style='background-color:#c4312b; color:#ffffff;
                                         padding:12px 35px;
                                         text-decoration:none;
                                         border-radius:25px;
                                         font-weight:bold;
                                         letter-spacing:4px;
                                         display:inline-block;'>
                                 GIVE
                               </a>
                           </div>
                           <div style='display:inline-block; vertical-align:middle; margin:10px 15px;'>
                               <img src='https://newsletter.lighthouseglobalmissions.org/assets/images/newsletter_logo_90.png'
                                    width='60'
                                    alt='Logo'
                                    style='display:block;'>
                           </div>
                           <div style='display:inline-block; vertical-align:middle; margin:10px 15px;'>
                               <a href='mailto:" . $reply_to . "?subject=Prayer%20Request'
                                  style='background-color:#4b6f9d;
                                         color:#ffffff;
                                         padding:12px 30px;
                                         text-decoration:none;
                                         border-radius:25px;
                                         display:inline-block;'>
                                 Let’s pray for you!
                               </a>
                           </div>
                         </div>
              
                       </td>
                     </tr>
              
                     <tr>
                       <td align='center' style='padding:20px 40px 40px 40px;'>
                         
                         <table width='100%' cellpadding='0' cellspacing='0' border='0'
                                style='border:1px solid #9fb3c9; padding:30px;'>
                           
                           <tr>
                             <td align='center' style='color:#ffffff;'>
                               
                               <h2 style='margin:0 0 20px 0; font-size:24px; letter-spacing:1px;'>
                                 Lighthouse Global Missions
              
                               </h2>
              
                               <p style='margin:0 0 15px 0; font-size:14px; color:#cdd6e0;'>
                                 Copyright © " . date('Y') . " Lighthouse Global Missions. All rights reserved.
                               </p>
              
                               <p style='margin:0 0 25px 0; font-size:13px; color:#cdd6e0;'>
                                 You are subscribed to LG Missions newsletter | <a href='{$unsubscribe_url}' style='color:#cdd6e0; text-decoration:underline;'>Unsubscribe</a>
                               </p>
              
                               <p style='margin:0; font-size:13px; color:#cdd6e0;'>
                                 <a href='https://www.facebook.com/LGMissions' style='color:#cdd6e0; text-decoration:none; margin:0 6px;'>Facebook</a> &middot;
                                 <a href='https://www.instagram.com/lgmissions' style='color:#cdd6e0; text-decoration:none; margin:0 6px;'>Instagram</a> &middot;
                                 <a href='https://www.youtube.com/@LGMISSIONS' style='color:#cdd6e0; text-decoration:none; margin:0 6px;'>YouTube</a> &middot;
                                 <a href='https://lgmissions.org/' style='color:#cdd6e0; text-decoration:none; margin:0 6px;'>Website</a>
                               </p>
              
                             </td>
                           </tr>
              
                         </table>
              
                       </td>
                     </tr>
              
                   </table>
                </div>
              </div>
            </div>
        </body>
        </html>";
    }

    private function get_confirmation_email_template($first_name, $confirmation_url, $signature, $logo_cid = null, $site_url = null)
    {
        $base = $site_url ? rtrim($site_url, '/') . '/' : base_url();
        $logo_src = 'https://newsletter.lighthouseglobalmissions.org/assets/images/newsletter_logo_90.png';

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Confirm Your Subscription</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #1da2f0 0%, #203550 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f8fafc; padding: 30px; border-radius: 0 0 10px 10px; }
                .button { display: inline-block; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; margin: 20px 0; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                 <img src='" . $logo_src . "' alt='Lighthouse Global Missions' style='max-height: 90px; width: auto; display: block; margin: 0 auto 10px;'>
                   
                    <h1> Lighthouse Global Missions</h1>
                    <p>Confirm Your Subscription</p>
                </div>
                <div class='content'>
                    <h2>Hello " . htmlspecialchars($first_name) . ",</h2>
                    <p>Thank you for subscribing to our newsletter! To complete your subscription and start receiving our ministry updates, prophetic messages, and event invitations, please confirm your email address by clicking the button below:</p>
                    
                    <div style='text-align: center;'>
                        <a href='" . $confirmation_url . "' class='button'>Confirm Subscription</a>
                    </div>
                    
                    <p>If the button doesn't work, you can copy and paste this link into your browser:</p>
                    <p style='word-break: break-all; color: #ffffffff;'>" . $confirmation_url . "</p>
                    
                    <p>If you didn't subscribe to our newsletter, you can safely ignore this email.</p>
                    
                    <div class='footer'>
                        <p>" . nl2br(htmlspecialchars($signature)) . "</p>
                    </div>
                </div>
            </div>
        </body>
        </html>";
    }

    public function convert_base64_images(&$content)
    {
        if (empty($content) || strpos($content, 'data:image/') === false) {
            return;
        }

        $upload_dir = FCPATH . 'uploads/newsletter_images/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }

        $public_base = 'https://newsletter.lighthouseglobalmissions.org/';
        if (!isset($_SERVER['HTTP_HOST']) || strpos($_SERVER['HTTP_HOST'], 'localhost') !== false) {
            $public_base = base_url();
        }

        // Match all data:image base64 sources
        if (preg_match_all('/src=["\'](data:image\/([a-zA-Z0-9\+\-\.]+);base64,([^"\']+)["\']/i', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $full_src = $match[1];
                $mime_ext = strtolower($match[2]);
                $base64_data = $match[3];

                if ($mime_ext === 'jpeg') {
                    $ext = 'jpg';
                } elseif ($mime_ext === 'svg+xml') {
                    $ext = 'svg';
                } else {
                    $ext = preg_replace('/[^a-z0-9]/', '', $mime_ext);
                }

                $image_data = base64_decode($base64_data);
                if ($image_data !== false) {
                    $filename = 'pasted_' . md5($image_data) . '.' . $ext;
                    $filepath = $upload_dir . $filename;

                    if (!file_exists($filepath)) {
                        @file_put_contents($filepath, $image_data);
                    }

                    $public_url = rtrim($public_base, '/') . '/uploads/newsletter_images/' . $filename;
                    $content = str_replace($full_src, $public_url, $content);
                }
            }
        }
    }

    public function normalize_images_in_content(&$content)
    {
        // First convert any embedded base64 images into physical files with public URLs
        $this->convert_base64_images($content);

        $public_base = 'https://newsletter.lighthouseglobalmissions.org';

        // Use a single regex pass to rewrite ALL img src attributes
        $content = preg_replace_callback(
            '/(<img\b[^>]*?\ssrc=)(["\'])(.*?)\2/is',
            function ($m) use ($public_base) {
                $tag_prefix = $m[1];
                $quote = $m[2];
                $src = trim($m[3]);

                // Already correct — keep it
                if (
                    strpos($src, $public_base . '/uploads/') === 0 ||
                    strpos($src, $public_base . '/assets/') === 0
                ) {
                    return $tag_prefix . $quote . $src . $quote;
                }

                // data: URI — leave for convert_base64_images to handle
                if (strpos($src, 'data:') === 0) {
                    return $tag_prefix . $quote . $src . $quote;
                }

                // Handle relative paths with ../ (e.g. ../../uploads/newsletter_images/file.jpg)
                // Strip all leading ../ sequences and get the clean relative path
                $stripped = preg_replace('#^(\.\./)+#', '', $src);
                if (strpos($stripped, 'uploads/') === 0 || strpos($stripped, 'assets/') === 0) {
                    return $tag_prefix . $quote . $public_base . '/' . $stripped . $quote;
                }

                // Extract just the path portion from full URLs
                $parsed = parse_url($src);
                $path = isset($parsed['path']) ? urldecode($parsed['path']) : $src;
                $path = ltrim($path, '/');

                // Strip any sub-folder prefix (e.g. lgnewsletter/uploads/...)
                if (strpos($path, 'lgnewsletter/') === 0) {
                    $path = substr($path, strlen('lgnewsletter/'));
                }

                // Rewrite any path containing uploads/ or assets/
                if (strpos($path, 'uploads/') !== false || strpos($path, 'assets/') !== false) {
                    // Extract from 'uploads/' or 'assets/' onwards
                    foreach (['uploads/', 'assets/'] as $segment) {
                        $pos = strpos($path, $segment);
                        if ($pos !== false) {
                            $path = substr($path, $pos);
                            return $tag_prefix . $quote . $public_base . '/' . $path . $quote;
                        }
                    }
                }

                // Anything else — leave untouched
                return $tag_prefix . $quote . $src . $quote;
            },
            $content
        );

        // Enforce max-width: 100% and height: auto inline on all images to fix layout issues in Gmail/iPads
        $content = preg_replace_callback(
            '/<img\b[^>]*>/is',
            function ($matches) {
                $img = $matches[0];
                if (stripos($img, 'style=') !== false) {
                    // Prepend to existing style
                    $img = preg_replace('/style=(["\'])/is', 'style=$1max-width: 100% !important; height: auto !important; ', $img);
                } else {
                    // Add style attribute
                    $img = str_replace('<img ', '<img style="max-width: 100% !important; height: auto !important;" ', $img);
                }
                return $img;
            },
            $content
        );
    }

    private function embed_images_in_content(&$content)
    {
        $this->normalize_images_in_content($content);
    }
}
?>