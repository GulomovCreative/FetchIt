<form action="[[~[[*id]]]]" method="post">
  <fieldset>

    <div>
      <label>[[%fetchit_label_name]]
        <input type="text" name="name" value="[[+fi.name]]"/>
      </label>
      <span data-error="name">[[+fi.error.name]]</span>
    </div>

    <div>
      <label>[[%fetchit_label_email]]
        <input type="text" name="email" value="[[+fi.email]]"/>
      </label>
      <span data-error="email">[[+fi.error.email]]</span>
    </div>

    <div>
      <label>[[%fetchit_label_message]]
        <textarea name="message" rows="5">[[+fi.message]]</textarea>
      </label>
      <span data-error="message">[[+fi.error.message]]</span>
    </div>

    <div>
      <button type="reset">[[%fetchit_reset]]</button>
      <button type="submit">[[%fetchit_submit]]</button>
    </div>

    <div role="status" data-success style="display: [[+fi.success:is=`1`:then=``:else=`none`]];">[[+fi.successMessage]]</div>
    <div role="alert" data-validation-error style="display: [[+fi.validation_error:is=`1`:then=``:else=`none`]];">[[+fi.validation_error_message]]</div>
  </fieldset>
</form>
