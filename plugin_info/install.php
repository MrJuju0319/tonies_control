<?php
function tonies_control_install() {}
function tonies_control_update() { tonies_control::deamon_stop(); }
function tonies_control_remove() { tonies_control::deamon_stop(); }
