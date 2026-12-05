<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Stands in for the admin session during one Field API request. The CRM models, has_access() and the
// Sales Agent scoping read the acting user from $this->session; for a tablet request that is this
// object, filled from the token's officer. Nothing is stored in a cookie or on disk.
class Field_session
{
    private $data;

    public function __construct(array $data = array())
    {
        $this->data = $data;
    }

    public function userdata($key = null)
    {
        if ($key === null) return $this->data;
        return $this->data[$key] ?? null;
    }

    public function set_userdata($key, $value = null)
    {
        if (is_array($key)) {
            foreach ($key as $k => $v) $this->data[$k] = $v;
            return;
        }
        $this->data[$key] = $value;
    }

    public function unset_userdata($key)
    {
        foreach ((array) $key as $k) unset($this->data[$k]);
    }

    public function has_userdata($key)
    {
        return isset($this->data[$key]);
    }

    public function flashdata($key = null)
    {
        return null;
    }

    public function set_flashdata($key, $value = null)
    {
    }

    public function sess_destroy()
    {
    }
}
