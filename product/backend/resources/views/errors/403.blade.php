@include('errors.500', [
    'code' => '403',
    'title' => 'Access Restricted',
    'heading' => 'Access restricted',
    'message' => 'Your current role does not have permission to open this resource. Contact your organization administrator if you need access.',
])
