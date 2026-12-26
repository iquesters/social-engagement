<?php

namespace Iquesters\SocialEngagement\Instagram;

use RuntimeException;

/** Instagram did not answer, or said no. The message is Instagram's own; it never holds a token. */
class InstagramFailed extends RuntimeException {}
