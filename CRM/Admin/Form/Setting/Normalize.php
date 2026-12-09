<?php
/*
 +--------------------------------------------------------------------------+
 | Copyright IT Bliss LLC (c) 2012-2013                                     |
 +--------------------------------------------------------------------------+
 | This program is free software: you can redistribute it and/or modify     |
 | it under the terms of the GNU Affero General Public License as published |
 | by the Free Software Foundation, either version 3 of the License, or     |
 | (at your option) any later version.                                      |
 |                                                                          |
 | This program is distributed in the hope that it will be useful,          |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of           |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the            |
 | GNU Affero General Public License for more details.                      |
 |                                                                          |
 | You should have received a copy of the GNU Affero General Public License |
 | along with this program.  If not, see <http://www.gnu.org/licenses/>.    |
 +--------------------------------------------------------------------------+
*/

class CRM_Admin_Form_Setting_Normalize extends CRM_Admin_Form_Setting {
  protected $_settings;
  protected $_country;

  function preProcess() {
    // Needs to be here as from is build before default values are set
    $this->_settings = CRM_Utils_Normalize::getSettings();
    if (!$this->_settings) $this->_settings = array();

    // Get the default country information for phone/zip formatting
    $this->_country = CRM_Core_BAO_Country::defaultContactCountry();

  }

  /**
   * Function to build the form
   *
   * @return None
   * @access public
   */
  public function buildQuickForm() {
    $this->applyFilter('__ALL__', 'trim');
    $this->assign('default_country', ($this->_country != NULL));

    $this->add('checkbox',
      'contact_FullFirst',
      ts('Capitalize first letter of each word in all names')
    );
    $this->add('checkbox',
      'contact_OrgCaps',
      ts('Capitalize organization names')
    );

    $this->add('checkbox',
      'phone_normalize',
      ts('Normalize phone numbers ('. $this->_country .', prefix intl with +)')
    );
    $this->add('checkbox',
      'phone_IntlPrefix',
      ts('Normalize local numbers as International')
    );

    $options = array(
      'O' => ts('City no format'),
      '1' => ts('Capitalize city names'),
      '2' => ts('Capitalize first letter of each word in city names')
    );
    $this->addRadio( 'address_CityCaps', ts(''), $options );

    $optionsStreet = array(
      'O' => ts('Street Address no format'),
      '1' => ts('Capitalize Street Address'),
      '2' => ts('Capitalize first letter of each word in Street Address, and directionals such as NE, NW, etc.')
    );
    $this->addRadio( 'address_StreetCaps', ts(''), $optionsStreet );
    
    $this->add('checkbox',
      'address_Zip',
      ts('Normalize zip codes and flag incorrect entries')
    );

    
    
    $this->addButtons(array(
      array(
        'type' => 'submit',
        'name' => ts('Save'),
        'isDefault' => TRUE,
      ),
      array(
        'type' => 'cancel',
        'name' => ts('Cancel'),
      ),
    ));
  }

  function setDefaultValues() {
    $defaults = $this->_settings;
    return $defaults;
  }

  /**
   * Function to process the form
   *
   * @access public
   * @return None
   */
  public function postProcess(){
    // store the submitted values in an array
    $params = $this->exportValues();

    // Save all settings
    foreach ($this->_elementIndex as $key => $dontcare) {
      $prefix = explode('_', $key);
      $prefix = reset($prefix);
      if (in_array($prefix, array('contact', 'phone', 'address'))) {
        CRM_Utils_Normalize::setSetting(CRM_Utils_Array::value($key, $params, 0), $key);
      }
    }
  } //end of function

} // end class
